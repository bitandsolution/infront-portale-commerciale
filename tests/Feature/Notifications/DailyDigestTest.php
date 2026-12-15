<?php

use App\Domain\Notifications\Data\DigestOutcome;
use App\Domain\Notifications\Data\DigestSection;
use App\Domain\Notifications\Services\DailyDigest;
use App\Domain\Proposals\Services\ProposalNotifications;
use App\Domain\Settings\Actions\UpdateSettings;
use App\Enums\DocumentStatus;
use App\Enums\NotificationType;
use App\Enums\ProposalStatus;
use App\Mail\DailyDigestMail;
use App\Models\Client;
use App\Models\Document;
use App\Models\NotificationLog;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\Season;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
| Daily digest of the proposals to admins and managers (D-541…D-543; slice RN, RN-01): due from the
| chosen time on the sending days, once a day per recipient, nothing when there is nothing to report;
| sections in approval, drafts since the last digest, waiting for the choice of the client, documents
| not generated; no amount. With the digest on, the e-mail of each sending for approval does not leave.
*/

beforeEach(function () {
    Mail::fake();
    $this->travelTo(Carbon::parse('2027-09-10 10:00', 'Europe/Rome'));
    $this->season = Season::factory()->forYear(2027)->create();
    $this->admin = User::factory()->admin()->create(['first_name' => 'Anna', 'last_name' => 'Neri']);
    $this->manager = User::factory()->manager()->create(['first_name' => 'Marta', 'last_name' => 'Bruni']);
    $this->agent = User::factory()->agent()->create(['first_name' => 'Luca', 'last_name' => 'Verdi']);
    User::factory()->manager()->inactive()->create();
    User::factory()->manager()->create(['activated_at' => null]);
});

function digestOn(object $test, array $values = []): void
{
    app(UpdateSettings::class)->handle(array_merge(['daily_digest_enabled' => 1], $values), $test->admin);
}

/**
 * A group of the agent with one variant per status, written at $at (Europe/Rome).
 *
 * @param  list<ProposalStatus>  $statuses
 */
function digestGroup(object $test, array $statuses, string $at, string $client = 'Birra Aurora S.p.A.'): ProposalGroup
{
    $test->travelTo(Carbon::parse($at, 'Europe/Rome'));
    $group = null;
    $clientId = Client::factory()->ownedBy($test->agent)->create(['company_name' => $client])->id;

    foreach ($statuses as $index => $status) {
        $proposal = Proposal::factory()->ownedBy($test->agent)->create(array_filter([
            'season_id' => $test->season->id,
            'client_id' => $clientId,
            'variant_letter' => chr(65 + $index),
            'proposal_group_id' => $group?->id,
        ], fn ($value) => $value !== null));
        $group ??= ProposalGroup::query()->findOrFail($proposal->proposal_group_id);
        $approved = $status === ProposalStatus::Approved;
        $version = ProposalVersion::factory()->create(['proposal_id' => $proposal->id, 'list_total' => '10000.00', 'final_total' => $approved ? '10000.00' : null]);

        if ($approved) {
            $version->forceFill(['number' => 1, 'frozen_at' => now(), 'frozen_by' => $test->admin->id])->save();
        }

        $proposal->forceFill([
            'status' => $status,
            'current_version_id' => $approved ? $version->id : null,
            'submitted_at' => $status !== ProposalStatus::Draft ? now() : null,
            'decided_at' => $approved ? now() : null,
            'decided_by' => $approved ? $test->admin->id : null,
        ])->save();
    }

    /** @var ProposalGroup $group */
    return $group;
}

function digestNumber(ProposalGroup $group): int
{
    return (int) Proposal::query()->where('proposal_group_id', $group->id)->where('variant_letter', 'A')->value('number');
}

function digestRun(object $test, string $at, bool $force = false): array
{
    $test->travelTo(Carbon::parse($at, 'Europe/Rome'));

    return app(DailyDigest::class)->run(now(), force: $force);
}

function digestMailTo(User $user): DailyDigestMail
{
    $found = null;
    Mail::assertQueued(DailyDigestMail::class, function (DailyDigestMail $mail) use ($user, &$found): bool {
        if ($mail->hasTo($user->email)) {
            $found = $mail;

            return true;
        }

        return false;
    });
    assert($found instanceof DailyDigestMail);

    return $found;
}

it('D-542: due from the chosen time, Monday to Friday, at the weekend only with the setting', function () {
    $digest = app(DailyDigest::class);
    $at = fn (string $moment): Carbon => Carbon::parse($moment, 'Europe/Rome');

    expect($digest->isDue($at('2027-09-13 09:00')))->toBeFalse();

    digestOn($this);
    expect($digest->isDue($at('2027-09-13 08:15')))->toBeFalse()
        ->and($digest->isDue($at('2027-09-13 08:30')))->toBeTrue()
        ->and($digest->isDue($at('2027-09-13 23:45')))->toBeTrue()
        ->and($digest->isDue($at('2027-09-18 09:00')))->toBeFalse();

    digestOn($this, ['daily_digest_time' => '18:00', 'daily_digest_weekends' => 1]);
    expect($digest->isDue($at('2027-09-18 17:45')))->toBeFalse()
        ->and($digest->isDue($at('2027-09-18 18:00')))->toBeTrue()
        // 18:00 in Rome is 16:00 UTC in September: the time of the setting is Italian time.
        ->and($digest->isDue(Carbon::parse('2027-09-13 16:00', 'UTC')))->toBeTrue()
        ->and($digest->isDue(Carbon::parse('2027-09-13 15:59', 'UTC')))->toBeFalse();
});

it('D-541, D-543: one e-mail to each active admin and manager, with the four sections and no amount', function () {
    digestOn($this);
    $pending = digestGroup($this, [ProposalStatus::Submitted, ProposalStatus::Submitted], '2027-09-11 11:00', 'Pasta Sole S.r.l.');
    $draft = digestGroup($this, [ProposalStatus::Draft], '2027-09-12 18:00', 'Birra | Aurora');
    digestGroup($this, [ProposalStatus::Draft], '2027-09-09 09:00', 'Vecchia bozza S.p.A.');
    $choice = digestGroup($this, [ProposalStatus::Approved, ProposalStatus::Approved], '2027-09-08 12:00', 'Caffè Nero S.p.A.');
    digestGroup($this, [ProposalStatus::Approved], '2027-09-08 12:00', 'Già scelta S.p.A.');
    $failed = digestGroup($this, [ProposalStatus::Approved], '2027-09-07 12:00', 'Acqua Viva S.p.A.');
    Document::query()->create([
        'proposal_group_id' => $failed->id,
        'proposal_id' => Proposal::query()->where('proposal_group_id', $failed->id)->value('id'),
        'proposal_version_id' => Proposal::query()->where('proposal_group_id', $failed->id)->value('current_version_id'),
        'document_type' => 'club',
        'status' => DocumentStatus::Failed,
        'last_error' => 'Prova',
    ]);

    $outcomes = digestRun($this, '2027-09-13 08:30');

    expect(array_map(fn (DigestOutcome $outcome): array => [$outcome->recipient->id, $outcome->result], $outcomes))
        ->toBe([[$this->admin->id, DigestOutcome::SENT], [$this->manager->id, DigestOutcome::SENT]])
        ->and(array_map(fn (DigestSection $section): string => $section->key, $outcomes[0]->sections))
        ->toBe([DigestSection::PENDING, DigestSection::DRAFTS, DigestSection::AWAITING_CHOICE, DigestSection::FAILED_DOCUMENTS])
        ->and(NotificationLog::query()->orderBy('id')->get()->map(fn (NotificationLog $log): array => [$log->type, $log->user_id, $log->proposal_id])->all())
        ->toBe([
            [NotificationType::DailyDigest, $this->admin->id, null],
            [NotificationType::DailyDigest, $this->manager->id, null],
        ]);

    $mail = digestMailTo($this->manager);
    $mail->assertHasSubject('Riepilogo proposte del 13/09/2027: 1 da approvare');
    $mail->assertSeeInHtml('Ciao Marta,');
    $mail->assertSeeInHtml('ecco la situazione delle proposte del portale il 13/09/2027 alle 08:30.');
    $mail->assertSeeInOrderInHtml([
        'In approvazione (1)', 'n. '.digestNumber($pending), 'Pasta Sole S.r.l.', 'Luca Verdi', 'Inviata il 11/09/2027, in attesa da 2 giorni',
        'Bozze nuove o modificate dall&#039;ultimo riepilogo (1)', 'n. '.digestNumber($draft), 'Birra / Aurora', 'Creata il 12/09/2027 18:00',
        'Approvate, in attesa della scelta del cliente (1)', 'n. '.digestNumber($choice), 'Caffè Nero S.p.A.', 'Approvata il 08/09/2027',
        'Documenti non riusciti (1)', 'n. '.digestNumber($failed), 'Acqua Viva S.p.A.',
    ], false);
    $mail->assertSeeInHtml(route('proposals.groups.show', $pending));
    $mail->assertSeeInHtml(route('pages.proposals_pending'));
    $mail->assertDontSeeInHtml('Vecchia bozza');
    $mail->assertDontSeeInHtml('Già scelta');
    $mail->assertDontSeeInHtml('€');
    $mail->assertDontSeeInHtml('10.000');
    expect($mail->attachments)->toBe([]);
});

it('RN-02: the groups in approval with a special request open the digest, without the text', function () {
    digestOn($this);
    $plain = digestGroup($this, [ProposalStatus::Submitted], '2027-09-10 11:00', 'Pasta Sole S.r.l.');
    $special = digestGroup($this, [ProposalStatus::Submitted], '2027-09-12 09:00', 'Birra Aurora S.p.A.');
    $special->forceFill(['has_special_request' => true, 'special_request' => 'Maglia celebrativa con il logo, fuori listino'])->save();
    $draft = digestGroup($this, [ProposalStatus::Draft], '2027-09-12 18:00', 'Bozza speciale S.p.A.');
    $draft->forceFill(['has_special_request' => true, 'special_request' => 'Da definire'])->save();

    $outcomes = digestRun($this, '2027-09-13 08:30');

    expect(array_map(fn (DigestSection $section): array => [$section->key, $section->total()], $outcomes[0]->sections))->toBe([
        [DigestSection::SPECIAL_REQUESTS, 1],
        [DigestSection::PENDING, 1],
        [DigestSection::DRAFTS, 1],
    ]);

    $mail = digestMailTo($this->admin);
    $mail->assertHasSubject('Riepilogo proposte del 13/09/2027: 2 da approvare');
    $mail->assertSeeInOrderInHtml([
        'Richieste speciali da approvare (1)', 'n. '.digestNumber($special), 'Birra Aurora S.p.A.', 'Inviata il 12/09/2027, in attesa da 1 giorno. Leggi la richiesta nel dettaglio',
        'In approvazione (1)', 'n. '.digestNumber($plain), 'Pasta Sole S.r.l.',
    ], false);
    $mail->assertDontSeeInHtml('Maglia celebrativa');
});

it('D-542: once a day per recipient; the next day the drafts are those after the last digest', function () {
    digestOn($this);
    digestGroup($this, [ProposalStatus::Submitted], '2027-09-10 11:00');
    digestGroup($this, [ProposalStatus::Draft], '2027-09-12 18:00', 'Prima bozza S.p.A.');

    digestRun($this, '2027-09-13 08:30');
    $again = digestRun($this, '2027-09-13 08:45');
    expect(array_column(array_map(fn (DigestOutcome $outcome): array => ['result' => $outcome->result], $again), 'result'))
        ->toBe([DigestOutcome::ALREADY_SENT, DigestOutcome::ALREADY_SENT])
        ->and(NotificationLog::query()->count())->toBe(2);

    digestGroup($this, [ProposalStatus::Draft], '2027-09-13 15:00', 'Seconda bozza S.p.A.');
    Mail::fake();
    $next = digestRun($this, '2027-09-14 08:30');

    expect($next[0]->result)->toBe(DigestOutcome::SENT)
        ->and(NotificationLog::query()->count())->toBe(4);
    $mail = digestMailTo($this->admin);
    $mail->assertSeeInHtml('Seconda bozza S.p.A.');
    $mail->assertDontSeeInHtml('Prima bozza S.p.A.');
});

it('D-542: nothing to report sends nothing and leaves the day free for a later check', function () {
    digestOn($this);
    digestGroup($this, [ProposalStatus::Approved], '2027-09-01 10:00');

    $outcomes = digestRun($this, '2027-09-13 08:30');
    expect(array_map(fn (DigestOutcome $outcome): string => $outcome->result, $outcomes))->toBe([DigestOutcome::EMPTY, DigestOutcome::EMPTY])
        ->and(NotificationLog::query()->count())->toBe(0);
    Mail::assertNothingQueued();

    digestGroup($this, [ProposalStatus::Submitted], '2027-09-13 10:00');
    digestRun($this, '2027-09-13 10:15');

    expect(NotificationLog::query()->count())->toBe(2);
    digestMailTo($this->admin)->assertHasSubject('Riepilogo proposte del 13/09/2027: 1 da approvare');
});

it('D-543: at most 20 groups per section, then "e altre N"', function () {
    digestOn($this);

    foreach (range(1, 22) as $index) {
        digestGroup($this, [ProposalStatus::Submitted], '2027-09-10 '.sprintf('%02d', 8 + intdiv($index, 4)).':'.sprintf('%02d', ($index % 4) * 10), 'Cliente '.$index);
    }

    $outcomes = digestRun($this, '2027-09-13 08:30');
    $section = $outcomes[0]->sections[0];

    expect($section->total())->toBe(22)
        ->and($section->rows)->toHaveCount(20)
        ->and($section->more)->toBe(2)
        ->and($section->rows[0]->client)->toBe('Cliente 1');
    digestMailTo($this->admin)->assertSeeInHtml('e altre 2: le trovi nel portale.');
});

it('D-541: with the digest on, the sending for approval sends no e-mail; off, it reaches admins and managers', function () {
    $group = digestGroup($this, [ProposalStatus::Submitted], '2027-09-13 10:00');
    $notifications = app(ProposalNotifications::class);

    digestOn($this);
    $notifications->submitted($group, $this->agent, false);
    expect(NotificationLog::query()->count())->toBe(0);

    app(UpdateSettings::class)->handle(['daily_digest_enabled' => 0], $this->admin);
    app(ProposalNotifications::class)->submitted($group, $this->agent, false);
    expect(NotificationLog::query()->orderBy('id')->pluck('type')->all())
        ->toBe([NotificationType::ProposalSubmitted, NotificationType::ProposalSubmitted]);
});

it('D-542: the command waits for its time, sends with --force and only shows with --dry-run', function () {
    digestGroup($this, [ProposalStatus::Submitted], '2027-09-10 11:00');
    $this->travelTo(Carbon::parse('2027-09-13 08:30', 'Europe/Rome'));

    $this->artisan('notifications:daily-digest')
        ->expectsOutputToContain('Riepilogo giornaliero non dovuto ora')
        ->assertSuccessful();

    $this->artisan('notifications:daily-digest', ['--force' => true, '--dry-run' => true])
        ->expectsOutputToContain('Anna Neri: riepilogo da inviare (In approvazione (1)). Prova: nessuna e-mail inviata.')
        ->assertSuccessful();
    expect(NotificationLog::query()->count())->toBe(0);

    digestOn($this);
    $this->artisan('notifications:daily-digest')
        ->expectsOutputToContain('Marta Bruni: riepilogo inviato (In approvazione (1)).')
        ->assertSuccessful();
    $this->artisan('notifications:daily-digest')
        ->expectsOutputToContain('Anna Neri: riepilogo di oggi già inviato.')
        ->assertSuccessful();
    expect(NotificationLog::query()->where('type', NotificationType::DailyDigest->value)->count())->toBe(2);
});

it('D-542: the scheduler runs the command every 15 minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'notifications:daily-digest'));

    expect($event)->not->toBeNull()
        ->and($event?->expression)->toBe('*/15 * * * *');
});
