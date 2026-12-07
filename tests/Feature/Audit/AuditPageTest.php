<?php

use App\Domain\Audit\Data\AuditSubject;
use App\Domain\Audit\Services\AuditLog;
use App\Enums\AuditAction;
use App\Enums\DocumentStatus;
use App\Models\AuditEvent;
use App\Models\Document;
use App\Models\Proposal;
use App\Models\ProposalVersion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Audit page (M10 RB-A3, RB-A4, FL-01, §7; M10-CA2, CA4; D-129, D-524; F8-01). The route is in the
| route × role matrix (RouteMatrixTest): admin 200, manager and agent 403. The events are written
| with AuditLog, as the Actions do; the page only reads them (M10-CA3: AuditEventsTableTest).
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['first_name' => 'Anna', 'last_name' => 'Bianchi']);
    $this->audit = app(AuditLog::class);
});

function auditPage(object $test, array $query = []): TestResponse
{
    return $test->actingAs($test->admin)->get(route('pages.audit', $query));
}

it('M10-CA4, D-129: only the admin opens the audit; manager and agent are refused', function () {
    auditPage($this)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Audit/Index'));

    $this->actingAs(User::factory()->manager()->create())->get(route('pages.audit'))->assertForbidden();
    $this->actingAs(User::factory()->agent()->create())->get(route('pages.audit'))->assertForbidden();
});

it('M10-CA2: a failed login shows date, attempted e-mail, reason and IP', function () {
    $this->travelTo(Carbon::parse('2027-06-01 09:15:30', 'Europe/Rome'));
    $this->audit->access(AuditAction::LoginFailed, null, AuditSubject::attemptedEmail('nessuno@example.test'), 'unknown_email');

    auditPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('events.total', 1)
        ->where('events.rows.0.at', '01/06/2027 09:15:30')
        ->where('events.rows.0.action', 'Login fallito')
        ->where('events.rows.0.area', 'Accessi')
        ->where('events.rows.0.object', 'nessuno@example.test')
        ->where('events.rows.0.reason', 'E-mail inesistente')
        ->where('events.rows.0.ip', '127.0.0.1')
        ->where('events.rows.0.user', '—'));
});

it('RB-A3: shows user and role, the values before and after, a deletion and the system', function () {
    $agent = User::factory()->agent()->create(['first_name' => 'Luca', 'last_name' => 'Rossi', 'email' => 'luca.rossi@example.test']);

    $this->audit->record(AuditAction::UserRoleChanged, $this->admin, AuditSubject::user($agent), ['role' => 'agent', 'is_active' => true], ['role' => 'manager']);
    $this->travel(1)->seconds();
    $this->audit->record(AuditAction::UserDeactivated, null, AuditSubject::user($agent));

    auditPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('events.rows.0.user', 'Sistema (server)')
        ->where('events.rows.0.changes', [])
        ->where('events.rows.1.user', 'Anna Bianchi · Admin')
        ->where('events.rows.1.action', 'Ruolo modificato')
        ->where('events.rows.1.objectType', 'Utente')
        ->where('events.rows.1.object', 'Luca Rossi (luca.rossi@example.test)')
        ->where('events.rows.1.changes', [
            ['field' => 'role', 'before' => 'agent', 'after' => 'manager'],
            ['field' => 'is_active', 'before' => 'sì', 'after' => null],
        ])
        ->where('events.rows.1.ip', null));
});

it('RB-A3: filters by period in Europe/Rome, user, system, area, action and object', function () {
    $agent = User::factory()->agent()->create();
    $other = User::factory()->agent()->create();

    // 31/5/2027 23:30 in Rome is 21:30 UTC: it belongs to the 31st, not to the 1st of June.
    $this->travelTo(Carbon::parse('2027-05-31 23:30', 'Europe/Rome'));
    $this->audit->access(AuditAction::LoginSucceeded, $agent);
    $this->travelTo(Carbon::parse('2027-06-01 00:30', 'Europe/Rome'));
    $this->audit->record(AuditAction::UserUpdated, $this->admin, AuditSubject::user($other), ['phone' => null], ['phone' => '06 000']);
    $this->travelTo(Carbon::parse('2027-06-02 10:00', 'Europe/Rome'));
    $this->audit->record(AuditAction::UserDeactivated, null, AuditSubject::user($agent));

    $actions = fn (array $query): array => auditPage($this, $query)->viewData('page')['props']['events']['rows'];
    $codes = fn (array $query): array => array_column($actions($query), 'actionCode');

    expect($codes(['dal' => '2027-06-01', 'al' => '2027-06-01']))->toBe(['user.updated'])
        ->and($codes(['al' => '2027-05-31']))->toBe(['access.login_succeeded'])
        ->and($codes(['dal' => '2027-06-01']))->toBe(['user.deactivated', 'user.updated'])
        ->and($codes(['utente' => (string) $this->admin->id]))->toBe(['user.updated'])
        ->and($codes(['utente' => 'sistema']))->toBe(['user.deactivated'])
        ->and($codes(['area' => 'access']))->toBe(['access.login_succeeded'])
        ->and($codes(['azione' => 'user.deactivated']))->toBe(['user.deactivated'])
        ->and($codes(['oggetto' => 'user', 'id' => (string) $other->id]))->toBe(['user.updated'])
        ->and($codes(['oggetto' => 'user']))->toHaveCount(3)
        // Unknown values are ignored rather than emptying the list.
        ->and($codes(['area' => 'reports', 'azione' => 'nothing', 'oggetto' => 'nothing']))->toHaveCount(3);

    auditPage($this, ['area' => 'users'])->assertInertia(fn (Assert $page) => $page
        ->where('filtered', true)
        ->where('filters.area', 'users')
        ->where('options.users.0.value', 'sistema')
        ->where('options.areas.0.label', 'Accessi'));
});

it('M10 §7: a period that ends before it starts is an error and lists nothing; an invalid date too', function () {
    $this->audit->access(AuditAction::LoginSucceeded, $this->admin);

    auditPage($this, ['dal' => '2027-06-02', 'al' => '2027-06-01'])->assertInertia(fn (Assert $page) => $page
        ->where('events', null)
        ->where('filterErrors.al', 'La data di fine non può essere prima della data di inizio.'));

    auditPage($this, ['dal' => '2027-02-30'])->assertInertia(fn (Assert $page) => $page
        ->where('events', null)
        ->where('filterErrors.dal', 'Inserisci una data valida.'));
});

it('D-524: 50 events per page, the newest first', function () {
    $this->travelTo(Carbon::parse('2027-06-01 09:00', 'Europe/Rome'));

    foreach (range(1, 51) as $minute) {
        $this->travel(1)->minutes();
        $this->audit->access(AuditAction::LoginSucceeded, $this->admin);
    }

    $last = AuditEvent::query()->orderByDesc('id')->value('id');
    $first = AuditEvent::query()->orderBy('id')->value('id');

    auditPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('events.total', 51)
        ->where('events.lastPage', 2)
        ->where('events.from', 1)
        ->where('events.to', 50)
        ->has('events.rows', 50)
        ->where('events.rows.0.id', $last));

    auditPage($this, ['pagina' => '2'])->assertInertia(fn (Assert $page) => $page
        ->where('events.page', 2)
        ->has('events.rows', 1)
        ->where('events.rows.0.id', $first));
});

it('M10 FL-01: the forced approvals of the season with reason and the link to the proposal', function () {
    $proposal = Proposal::factory()->create();
    $this->audit->record(AuditAction::ProposalForced, $this->admin, AuditSubject::proposal($proposal), [], ['forced' => true], 'Accordo del direttore commerciale');
    $this->audit->record(AuditAction::ProposalApproved, $this->admin, AuditSubject::proposal($proposal));

    auditPage($this, ['azione' => 'proposal.forced'])->assertInertia(fn (Assert $page) => $page
        ->where('events.total', 1)
        ->where('events.rows.0.action', 'Approvazione forzata oltre la disponibilità')
        ->where('events.rows.0.reason', 'Accordo del direttore commerciale')
        ->where('events.rows.0.object', 'Proposta n. '.$proposal->number)
        ->where('events.rows.0.objectUrl', route('proposals.groups.show', $proposal->proposal_group_id)));
});

it('M10-RB-A4, D-524: the admin opens the audit of a group: its variants and documents, not the other proposals', function () {
    $a = Proposal::factory()->create();
    $b = Proposal::factory()->create(['proposal_group_id' => $a->proposal_group_id, 'variant_letter' => 'B', 'agent_id' => $a->agent_id, 'client_id' => $a->client_id, 'season_id' => $a->season_id]);
    $other = Proposal::factory()->create();
    $document = Document::query()->create([
        'proposal_group_id' => $a->proposal_group_id,
        'proposal_id' => $a->id,
        'proposal_version_id' => ProposalVersion::factory()->create(['proposal_id' => $a->id])->id,
        'document_type' => 'club',
        'status' => DocumentStatus::Queued->value,
    ]);

    $this->audit->record(AuditAction::ProposalSubmitted, $a->agent, AuditSubject::proposal($a));
    $this->audit->record(AuditAction::ProposalSubmitted, $a->agent, AuditSubject::proposal($b));
    $this->audit->record(AuditAction::DocumentRequested, $this->admin, AuditSubject::document($document, $a));
    $this->audit->record(AuditAction::ProposalSubmitted, $other->agent, AuditSubject::proposal($other));

    $url = route('pages.audit', ['gruppo' => $a->proposal_group_id]);

    $this->actingAs($this->admin)->get(route('proposals.groups.show', $a->proposal_group_id))
        ->assertInertia(fn (Assert $page) => $page->where('group.auditUrl', $url));

    $rows = $this->actingAs($this->admin)->get($url)->viewData('page')['props']['events']['rows'];
    expect(array_column($rows, 'object'))->toEqualCanonicalizing([
        'Proposta n. '.$a->number,
        'Proposta n. '.$b->number,
        'Documento della proposta n. '.$a->number,
    ])->and(array_unique(array_column($rows, 'objectUrl')))->toBe([route('proposals.groups.show', $a->proposal_group_id)]);

    // The manager sees the group but not the audit (D-129).
    $this->actingAs(User::factory()->manager()->create())->get(route('proposals.groups.show', $a->proposal_group_id))
        ->assertInertia(fn (Assert $page) => $page->where('group.auditUrl', null));
});

it('M10 §8: the event of a deleted draft stays, without a link', function () {
    $proposal = Proposal::factory()->create();
    $this->audit->record(AuditAction::ProposalDraftDeleted, $proposal->agent, AuditSubject::proposal($proposal), ['number' => $proposal->number]);
    $proposal->delete();

    auditPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('events.rows.0.object', 'Proposta n. '.$proposal->number)
        ->where('events.rows.0.objectUrl', null)
        ->where('events.rows.0.changes.0', ['field' => 'number', 'before' => (string) $proposal->number, 'after' => null]));
});
