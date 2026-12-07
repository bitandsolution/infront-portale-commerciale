<?php

use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| R-07 Accessi (M10 §5, FL-02, §7; D-129, D-525; F8-05): logins by user and failed accesses by
| attempted e-mail in a period of days of Europe/Rome, active users without a login since N days.
| The events are written as the access audit leaves them; the route is in the route × role matrix
| (RouteMatrixTest: admin 200, manager and agent 403).
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Europe/Rome'));
    $this->admin = User::factory()->admin()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'last_login_at' => now()]);
    $this->anna = User::factory()->agent()->create(['first_name' => 'Anna', 'last_name' => 'Verdi', 'email' => 'anna@example.test', 'last_login_at' => Carbon::parse('2027-09-14 09:00', 'Europe/Rome')->utc()]);
    $this->luca = User::factory()->agent()->create(['first_name' => 'Luca', 'last_name' => 'Neri', 'email' => 'luca@example.test', 'last_login_at' => Carbon::parse('2027-07-01 09:00', 'Europe/Rome')->utc()]);
    $this->ugo = User::factory()->manager()->create(['first_name' => 'Ugo', 'last_name' => 'Bassi', 'last_login_at' => null]);
    User::factory()->agent()->create(['is_active' => false, 'deactivated_at' => now(), 'last_login_at' => null]);
});

function r07Event(AuditAction $action, string $at, ?User $user = null, ?string $email = null, string $ip = '10.0.0.1'): void
{
    AuditEvent::query()->create([
        'occurred_at' => Carbon::parse($at, 'Europe/Rome')->utc(),
        'user_id' => $user?->id,
        'user_name' => $user?->fullName(),
        'user_role' => $user?->role->value,
        'area' => 'access',
        'action' => $action->value,
        'object_type' => 'user',
        'object_id' => $user?->id,
        'object_label' => $user !== null ? $user->fullName().' ('.$user->email.')' : $email,
        'ip_address' => $ip,
    ]);
}

function r07Get(object $test, array $query = []): TestResponse
{
    return $test->actingAs($test->admin)->get(route('pages.reports_access', $query));
}

it('R-07, D-525: successful logins by user in the period, with the last one and its IP', function () {
    r07Event(AuditAction::LoginSucceeded, '2027-09-01 08:00', $this->anna);
    r07Event(AuditAction::LoginSucceeded, '2027-09-14 09:00', $this->anna, ip: '10.0.0.7');
    r07Event(AuditAction::LoginSucceeded, '2027-09-10 18:00', $this->luca);
    // Outside the default period (the last 30 days, 17/8…15/9): not counted.
    r07Event(AuditAction::LoginSucceeded, '2027-08-16 23:30', $this->luca);
    r07Event(AuditAction::Logout, '2027-09-14 10:00', $this->anna);

    r07Get($this)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Access')
        ->where('filters', ['dal' => '2027-08-17', 'al' => '2027-09-15', 'giorni' => '30'])
        ->where('report.logins', [
            ['userId' => $this->anna->id, 'name' => 'Anna Verdi', 'role' => 'Agente', 'active' => true, 'count' => 2, 'lastAt' => '14/09/2027 09:00', 'lastIp' => '10.0.0.7'],
            ['userId' => $this->luca->id, 'name' => 'Luca Neri', 'role' => 'Agente', 'active' => true, 'count' => 1, 'lastAt' => '10/09/2027 18:00', 'lastIp' => '10.0.0.1'],
        ]));

    r07Get($this, ['dal' => '2027-08-16', 'al' => '2027-08-16'])->assertInertia(fn (Assert $page) => $page
        ->where('report.logins.0.name', 'Luca Neri')
        ->where('report.logins.0.lastAt', '16/08/2027 23:30'));
});

it('R-07, D-525, FL-02: failed accesses grouped by attempted e-mail, with the locks, the last IP and date', function () {
    foreach (['09:00', '09:01', '09:02', '09:03', '09:04'] as $minute) {
        r07Event(AuditAction::LoginFailed, "2027-09-12 {$minute}", $this->anna, ip: '203.0.113.9');
    }
    r07Event(AuditAction::LockedOut, '2027-09-12 09:04', $this->anna, ip: '203.0.113.9');
    r07Event(AuditAction::TwoFactorFailed, '2027-09-13 11:00', $this->anna, ip: '203.0.113.10');
    r07Event(AuditAction::LoginFailed, '2027-09-11 07:00', email: 'mario@altro.test', ip: '198.51.100.4');

    r07Get($this)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('report.failures', [
            ['email' => 'anna@example.test', 'user' => 'Anna Verdi', 'attempts' => 6, 'lockouts' => 1, 'lastAt' => '13/09/2027 11:00', 'lastIp' => '203.0.113.10'],
            ['email' => 'mario@altro.test', 'user' => null, 'attempts' => 1, 'lockouts' => 0, 'lastAt' => '11/09/2027 07:00', 'lastIp' => '198.51.100.4'],
        ]));
});

it('R-07, D-525: inactive users are the active ones without a login since the days of the filter, or never', function () {
    r07Get($this)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('report.inactive', 2)
        ->where('report.inactive.0.name', 'Ugo Bassi')
        ->where('report.inactive.0.lastLogin', null)
        ->where('report.inactive.0.daysSince', null)
        ->where('report.inactive.1.name', 'Luca Neri')
        ->where('report.inactive.1.lastLogin', '01/07/2027 09:00')
        ->where('report.inactive.1.daysSince', 76));

    r07Get($this, ['giorni' => '90'])->assertInertia(fn (Assert $page) => $page
        ->has('report.inactive', 1)
        ->where('report.inactive.0.name', 'Ugo Bassi'));
});

it('M10 §7: a wrong period or number of days is refused without a report', function () {
    r07Get($this, ['dal' => '2027-09-10', 'al' => '2027-09-01', 'giorni' => '0'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('report', null)
        ->where('filterErrors.al', 'La data di fine non può essere prima della data di inizio.')
        ->where('filterErrors.giorni', 'Inserisci un numero di giorni da 1 a 365.'));

    r07Get($this, ['dal' => '31/12/2027'])->assertInertia(fn (Assert $page) => $page
        ->where('report', null)
        ->where('filterErrors.dal', 'Inserisci una data valida.'));
});
