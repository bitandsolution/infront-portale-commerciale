<?php

use App\Enums\AuditAction;
use App\Enums\Role;
use App\Mail\AccessLinkMail;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
| Users before the go-live (D-229, D-529; slice F9-01): users:import from a fictitious CSV, without
| e-mails, and users:send-activations on the go-live day. No data of the old system in the tests (§7).
*/

beforeEach(function () {
    Mail::fake();
});

/**
 * A CSV with the given header and rows.
 *
 * @param  list<string>  $header
 * @param  list<list<string>>  $rows
 */
function usersCsv(array $rows, array $header = ['nome', 'cognome', 'email', 'ruolo'], string $separator = ';'): string
{
    $path = tempnam(sys_get_temp_dir(), 'utenti').'.csv';
    $handle = fopen($path, 'w');
    assert($handle !== false);
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, $header, $separator, '"', '');

    foreach ($rows as $row) {
        fputcsv($handle, $row, $separator, '"', '');
    }

    fclose($handle);

    return $path;
}

/**
 * @return list<list<string>>
 */
function usersRows(): array
{
    return [
        ['Mario', 'Rossi', 'Mario.Rossi@example.test', 'agente'],
        ['Nicol&ograve;', 'Bianchi', 'nicolo.bianchi@example.test', 'Gestore'],
        ['Anna', 'Verdi', 'anna.verdi@example.test', 'admin'],
        ['Luca', 'Neri', 'non-una-email', 'agente'],
        ['Sara', 'Gialli', 'sara.gialli@example.test', 'direttore'],
        ['Mario', 'Rossi bis', 'mario.rossi@example.test', 'agente'],
        ['', 'Senza nome', 'senza.nome@example.test', 'agente'],
    ];
}

it('D-529: creates the users of the CSV with role and decoded names, without e-mails', function () {
    $this->artisan('users:import', ['file' => usersCsv(usersRows())])
        ->expectsOutputToContain('Utenti creati: 3')
        ->expectsOutputToContain('Righe non importate: 4')
        ->expectsOutputToContain('Riga 5 non importata')
        ->expectsOutputToContain('ruolo «direttore» non valido')
        ->expectsOutputToContain('Riga 7 non importata: l\'e-mail mario.rossi@example.test è già in una riga precedente del file')
        ->assertSuccessful();

    $mario = User::query()->where('email', 'mario.rossi@example.test')->sole();
    expect($mario->role)->toBe(Role::Agent)
        ->and($mario->is_active)->toBeTrue()
        ->and($mario->activated_at)->toBeNull()
        ->and($mario->two_factor_confirmed_at)->toBeNull();

    expect(User::query()->where('email', 'nicolo.bianchi@example.test')->sole())
        ->first_name->toBe('Nicolò')
        ->role->toBe(Role::Manager);
    expect(User::query()->where('email', 'anna.verdi@example.test')->sole()->role)->toBe(Role::Admin);
    expect(User::query()->count())->toBe(3);

    Mail::assertNothingQueued();
    expect(DB::table('password_reset_tokens')->count())->toBe(0);
});

it('D-529: records user.created by the system for every created user', function () {
    $this->artisan('users:import', ['file' => usersCsv(usersRows())])->assertSuccessful();

    $events = AuditEvent::query()->where('action', AuditAction::UserCreated->value)->get();

    expect($events)->toHaveCount(3)
        ->and($events->pluck('user_id')->unique()->all())->toBe([null])
        ->and($events->pluck('user_name')->unique()->all())->toBe([AuditEvent::SYSTEM]);
});

it('D-529: --dry-run prints the report and saves nothing', function () {
    $this->artisan('users:import', ['file' => usersCsv(usersRows()), '--dry-run' => true])
        ->expectsOutputToContain('Prova senza salvare')
        ->expectsOutputToContain('Utenti creati: 3')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(0)
        ->and(AuditEvent::query()->count())->toBe(0);
});

it('D-529: leaves an e-mail already in the portal as it is, so the command can run again', function () {
    $existing = User::factory()->manager()->create(['email' => 'mario.rossi@example.test', 'first_name' => 'Marietto']);

    $this->artisan('users:import', ['file' => usersCsv(usersRows())])
        ->expectsOutputToContain('Utenti creati: 2')
        ->expectsOutputToContain('E-mail già presenti nel portale, utenti non modificati: 1')
        ->assertSuccessful();

    expect($existing->fresh())->first_name->toBe('Marietto')->role->toBe(Role::Manager);

    $this->artisan('users:import', ['file' => usersCsv(usersRows())])
        ->expectsOutputToContain('Utenti creati: 0')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(3);
});

it('D-529: reads commas, columns in any order and the optional phone', function () {
    $path = usersCsv(
        [['agente', 'giulia.neri@example.test', 'Neri', 'Giulia', '+39 333 1234567']],
        ['ruolo', 'email', 'cognome', 'nome', 'telefono'],
        ',',
    );

    $this->artisan('users:import', ['file' => $path])->expectsOutputToContain('Utenti creati: 1')->assertSuccessful();

    expect(User::query()->where('email', 'giulia.neri@example.test')->sole())
        ->first_name->toBe('Giulia')
        ->phone->toBe('+39 333 1234567');
});

it('D-529: refuses a file without the required columns or that does not exist', function () {
    $this->artisan('users:import', ['file' => usersCsv([['Mario', 'mario@example.test']], ['nome', 'email'])])
        ->expectsOutputToContain('nome, cognome, email, ruolo')
        ->assertFailed();

    $this->artisan('users:import', ['file' => '/tmp/non-esiste.csv'])
        ->expectsOutputToContain('non si legge')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('§5.6.4: sends the activation link to the users still waiting, after confirmation', function () {
    $this->artisan('users:import', ['file' => usersCsv(usersRows())])->assertSuccessful();
    $active = User::factory()->create(['email' => 'gia.attivo@example.test']);
    User::factory()->inactive()->withoutTwoFactor()->create(['activated_at' => null, 'email' => 'disattivato@example.test']);

    $this->artisan('users:send-activations')
        ->expectsOutputToContain('Utenti in attesa del link di attivazione: 3')
        ->expectsConfirmation('Inviare il link di attivazione (valido 48 ore) a 3 utenti? I link inviati prima smettono di funzionare.', 'yes')
        ->expectsOutputToContain('Link di attivazione inviati: 3')
        ->assertSuccessful();

    Mail::assertQueuedCount(3);
    Mail::assertQueued(AccessLinkMail::class, fn (AccessLinkMail $mail): bool => $mail->hasTo('mario.rossi@example.test'));
    Mail::assertNotQueued(AccessLinkMail::class, fn (AccessLinkMail $mail): bool => $mail->hasTo($active->email));
    Mail::assertNotQueued(AccessLinkMail::class, fn (AccessLinkMail $mail): bool => $mail->hasTo('disattivato@example.test'));

    $events = AuditEvent::query()->where('action', AuditAction::UserAccessLinkSent->value)->get();
    expect($events)->toHaveCount(3)
        ->and($events->pluck('user_name')->unique()->all())->toBe([AuditEvent::SYSTEM]);
});

it('§5.6.4: --dry-run and a refused confirmation send nothing; --email limits the sending', function () {
    $this->artisan('users:import', ['file' => usersCsv(usersRows())])->assertSuccessful();

    $this->artisan('users:send-activations', ['--dry-run' => true])
        ->expectsOutputToContain('Prova: nessuna e-mail inviata.')
        ->assertSuccessful();

    $this->artisan('users:send-activations')
        ->expectsConfirmation('Inviare il link di attivazione (valido 48 ore) a 3 utenti? I link inviati prima smettono di funzionare.', 'no')
        ->expectsOutputToContain('Operazione annullata')
        ->assertSuccessful();

    Mail::assertNothingQueued();

    $this->artisan('users:send-activations', ['--email' => ['Anna.Verdi@example.test']])
        ->expectsOutputToContain('Utenti in attesa del link di attivazione: 1')
        ->expectsConfirmation('Inviare il link di attivazione (valido 48 ore) a 1 utenti? I link inviati prima smettono di funzionare.', 'yes')
        ->assertSuccessful();

    Mail::assertQueuedCount(1);
    Mail::assertQueued(AccessLinkMail::class, fn (AccessLinkMail $mail): bool => $mail->hasTo('anna.verdi@example.test'));
});
