<?php

use App\Domain\Sports\Services\CurrentSeason;
use App\Enums\ProposalStatus;
use App\Models\Club;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\ProposalVersionClub;
use App\Models\Season;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| R-01 Dashboard proposte and R-02 Proposte per agente (M10 §5, RB-R1…RB-R3, §7; D-130, D-134,
| D-522; F8-02). The proposals are written directly with their frozen versions, as the approval
| leaves them; the routes are in the route × role matrix (RouteMatrixTest: admin and manager 200,
| agent 403).
|
| Figures of the season (club values of the specifications, D-097: 155.680 € − 15% = 132.328 €):
|   A approved   155.680,00 → 132.328,00 (its variant B "not chosen" never counts)
|   B approved   100.000,00 → 100.000,00
|   C approved, two variants still approved (client's choice pending): 50.000 and 60.000
|   D rejected, E submitted, F draft, G cancelled (70.000)
| Sold 232.328,00 on a list of 255.680,00: average discount 23.352 / 255.680 = 9,1%;
| approval rate 3 / (3 + 1) = 75,0%.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Europe/Rome'));
    $this->season = Season::factory()->forYear(2027)->create();
    $this->admin = User::factory()->admin()->create();
    $this->manager = User::factory()->manager()->create();
    $this->anna = User::factory()->agent()->create(['first_name' => 'Anna', 'last_name' => 'Verdi']);
    $this->luca = User::factory()->agent()->create(['first_name' => 'Luca', 'last_name' => 'Neri']);
    $this->idle = User::factory()->agent()->create(['first_name' => 'Ugo', 'last_name' => 'Bassi']);
    $this->lazio = Club::factory()->infront()->create(['name' => 'SS Lazio']);
    $this->genoa = Club::factory()->infront()->create(['name' => 'Genoa CFC']);
});

/**
 * A group of variants with its frozen versions. Each variant: [status, list, final, club]; the
 * versions are frozen at the approval date, the group created at $created.
 *
 * @param  list<array{0: ProposalStatus, 1?: string, 2?: string, 3?: Club}>  $variants
 */
function rpGroup(object $test, User $agent, array $variants, string $created = '2027-07-01 10:00', ?string $approved = '2027-07-10 10:00', ?Season $season = null): ProposalGroup
{
    $test->travelTo(Carbon::parse($created, 'Europe/Rome'));
    $season ??= $test->season;
    $group = null;

    foreach ($variants as $index => $variant) {
        [$status, $list, $final, $club] = $variant + [1 => '0.00', 2 => null, 3 => null];

        $proposal = Proposal::factory()->ownedBy($agent)->create(array_filter([
            'season_id' => $season->id,
            'variant_letter' => chr(65 + $index),
            'proposal_group_id' => $group?->id,
            'client_id' => $group?->client_id,
        ], fn ($value) => $value !== null));
        $group ??= ProposalGroup::query()->findOrFail($proposal->proposal_group_id);

        $version = ProposalVersion::factory()->create(['proposal_id' => $proposal->id, 'list_total' => $list, 'final_total' => $final]);

        if ($club instanceof Club) {
            ProposalVersionClub::factory()->create(['proposal_version_id' => $version->id, 'club_id' => $club->id]);
        }

        $decided = in_array($status, [ProposalStatus::Approved, ProposalStatus::Cancelled, ProposalStatus::NotChosen, ProposalStatus::Rejected], true) && $approved !== null;

        if (in_array($status, [ProposalStatus::Approved, ProposalStatus::Cancelled, ProposalStatus::NotChosen], true)) {
            $version->forceFill(['number' => 1, 'frozen_at' => Carbon::parse($approved ?? $created, 'Europe/Rome'), 'frozen_by' => $test->admin->id])->save();
        }

        $proposal->forceFill([
            'status' => $status,
            'current_version_id' => $version->number !== null ? $version->id : null,
            'submitted_at' => $status !== ProposalStatus::Draft ? Carbon::parse($created, 'Europe/Rome') : null,
            'decided_at' => $decided ? Carbon::parse($approved, 'Europe/Rome') : null,
            'decided_by' => $decided ? $test->admin->id : null,
            'cancelled_at' => $status === ProposalStatus::Cancelled ? Carbon::parse($approved, 'Europe/Rome')->addDay() : null,
            'cancelled_by' => $status === ProposalStatus::Cancelled ? $test->admin->id : null,
        ])->save();
    }

    $test->travelTo(Carbon::parse('2027-09-15 10:00', 'Europe/Rome'));

    /** @var ProposalGroup $group */
    return $group;
}

function rpSeason(object $test): void
{
    rpGroup($test, $test->anna, [
        [ProposalStatus::Approved, '155680.00', '132328.00', $test->lazio],
        [ProposalStatus::NotChosen, '999.00', '999.00', $test->genoa],
    ], '2027-06-20 09:00', '2027-07-02 12:00');
    rpGroup($test, $test->anna, [[ProposalStatus::Approved, '100000.00', '100000.00', $test->genoa]], '2027-07-05 09:00', '2027-08-01 12:00');
    rpGroup($test, $test->luca, [
        [ProposalStatus::Approved, '50000.00', '50000.00', $test->lazio],
        [ProposalStatus::Approved, '60000.00', '60000.00', $test->lazio],
    ], '2027-07-06 09:00', '2027-08-02 12:00');
    rpGroup($test, $test->luca, [[ProposalStatus::Rejected, '40000.00', null, $test->genoa]], '2027-07-07 09:00', '2027-07-20 12:00');
    rpGroup($test, $test->luca, [[ProposalStatus::Submitted, '30000.00', null, $test->lazio]], '2027-08-10 09:00', null);
    rpGroup($test, $test->anna, [[ProposalStatus::Draft, '20000.00', null, $test->lazio]], '2027-08-11 09:00', null);
    rpGroup($test, $test->anna, [[ProposalStatus::Cancelled, '70000.00', '70000.00', $test->genoa]], '2027-06-01 09:00', '2027-06-15 12:00');
}

function rpGet(object $test, string $page, array $query = [], ?User $user = null): TestResponse
{
    return $test->actingAs($user ?? $test->manager)
        ->withSession([CurrentSeason::SESSION_KEY => $test->season->id])
        ->get(route('pages.'.$page, $query));
}

function rpSummary(object $test, array $query = []): array
{
    return rpGet($test, 'reports_proposals', $query)->viewData('page')['props']['report']['summary'];
}

it('R-01, D-522: proposals by status, sold value, average discount, approval rate and choice pending', function () {
    rpSeason($this);

    rpGet($this, 'reports_proposals')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Proposals')
        ->where('season', '2027-28')
        ->where('report.summary.total', 6)
        ->where('report.summary.counts', [
            ['status' => 'draft', 'label' => 'Bozza', 'count' => 1],
            ['status' => 'submitted', 'label' => 'In approvazione', 'count' => 1],
            ['status' => 'approved', 'label' => 'Approvata', 'count' => 3],
            ['status' => 'rejected', 'label' => 'Rifiutata', 'count' => 1],
        ])
        ->where('report.summary.sold', ['count' => 2, 'list' => '255.680,00', 'final' => '232.328,00', 'discount' => '9,1'])
        ->where('report.summary.awaitingChoice', ['count' => 1, 'max' => '60.000,00'])
        ->where('report.summary.approvalRate', '75,0')
        ->where('report.summary.cancelled', null));
});

it('M10 RB-R3, D-522: the cancelled proposals are out of the sold value and shown with their filter', function () {
    rpSeason($this);

    $summary = rpSummary($this, ['annullate' => '1']);
    expect($summary['total'])->toBe(7)
        ->and($summary['sold']['final'])->toBe('232.328,00')
        ->and($summary['cancelled'])->toBe(['count' => 1, 'final' => '70.000,00'])
        ->and(array_column($summary['counts'], 'count', 'status'))->toMatchArray(['cancelled' => 1]);

    expect(rpSummary($this, ['stato' => 'cancelled'])['total'])->toBe(1);
});

it('M10 RB-R2: the value is the one of the current frozen version, not of the first one', function () {
    $group = rpGroup($this, $this->anna, [[ProposalStatus::Approved, '155680.00', '155680.00', $this->lazio]]);
    $proposal = Proposal::query()->where('proposal_group_id', $group->id)->firstOrFail();
    $second = ProposalVersion::factory()->create(['proposal_id' => $proposal->id, 'list_total' => '155680.00', 'final_total' => '132328.00']);
    $second->forceFill(['number' => 2, 'frozen_at' => now(), 'frozen_by' => $this->admin->id])->save();
    $proposal->forceFill(['current_version_id' => $second->id])->save();

    expect(rpSummary($this)['sold'])->toBe(['count' => 1, 'list' => '155.680,00', 'final' => '132.328,00', 'discount' => '15,0']);
});

it('M10 RB-R1, §7: the season of the bar, the period on the creation or on the approval date, club, agent and status', function () {
    rpSeason($this);
    rpGroup($this, $this->anna, [[ProposalStatus::Approved, '1000.00', '1000.00', $this->lazio]], season: Season::factory()->forYear(2028)->create());

    // July by creation: A? no (20/6); B, C, D yes.
    expect(rpSummary($this, ['dal' => '2027-07-01', 'al' => '2027-07-31'])['total'])->toBe(3)
        // August by approval: B and C (approved 1-2/8); D rejected and E pending have no approval date.
        ->and(rpSummary($this, ['data' => 'approvazione', 'dal' => '2027-08-01', 'al' => '2027-08-31'])['total'])->toBe(2)
        ->and(rpSummary($this, ['data' => 'approvazione', 'dal' => '2027-08-01'])['sold']['final'])->toBe('100.000,00')
        // Lazio is in A, C, E and F.
        ->and(rpSummary($this, ['club' => (string) $this->lazio->id])['total'])->toBe(4)
        ->and(rpSummary($this, ['agente' => (string) $this->luca->id])['total'])->toBe(3)
        ->and(rpSummary($this, ['stato' => 'approved'])['total'])->toBe(3)
        // A not valid status (or "not chosen") is ignored.
        ->and(rpSummary($this, ['stato' => 'not_chosen'])['total'])->toBe(6);

    rpGet($this, 'reports_proposals', ['dal' => '2027-08-01', 'al' => '2027-07-01'])->assertInertia(fn (Assert $page) => $page
        ->where('report', null)
        ->where('filterErrors.al', 'La data di fine non può essere prima della data di inizio.'));

    rpGet($this, 'reports_proposals')->assertInertia(fn (Assert $page) => $page
        ->where('options.clubs', [
            ['value' => (string) $this->genoa->id, 'label' => 'Genoa CFC'],
            ['value' => (string) $this->lazio->id, 'label' => 'SS Lazio'],
        ])
        ->where('options.bases.1', ['value' => 'approvazione', 'label' => 'Data di approvazione']));
});

it('R-02, D-522: proposals per agent with the sold value and the approval rate; active agents without proposals too', function () {
    rpSeason($this);

    rpGet($this, 'reports_agents')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Agents')
        ->has('report.agents', 3)
        ->where('report.agents.0.name', 'Anna Verdi')
        ->where('report.agents.0.total', 3)
        ->where('report.agents.0.drafts', 1)
        ->where('report.agents.0.approved', 2)
        ->where('report.agents.0.sold', '232.328,00')
        ->where('report.agents.0.approvalRate', '100,0')
        ->where('report.agents.0.cancelled', null)
        ->where('report.agents.1.name', 'Luca Neri')
        ->where('report.agents.1.total', 3)
        ->where('report.agents.1.submitted', 1)
        ->where('report.agents.1.approved', 1)
        ->where('report.agents.1.rejected', 1)
        ->where('report.agents.1.sold', '0,00')
        ->where('report.agents.1.approvalRate', '50,0')
        ->where('report.agents.2.name', 'Ugo Bassi')
        ->where('report.agents.2.total', 0)
        ->where('report.agents.2.approvalRate', null)
        ->where('report.agents.0.url', route('pages.reports_proposals', ['agente' => $this->anna->id, 'data' => 'creazione'])));

    $rows = rpGet($this, 'reports_agents', ['annullate' => '1'])->viewData('page')['props']['report']['agents'];
    expect($rows[0]['cancelled'])->toBe(1)->and($rows[0]['total'])->toBe(4);

    // With a filter the agents without matching proposals are not listed.
    expect(rpGet($this, 'reports_agents', ['stato' => 'rejected'])->viewData('page')['props']['report']['agents'])->toHaveCount(1);
});

it('D-134: admin and manager see R-01 and R-02, the agent does not', function () {
    rpGet($this, 'reports_proposals', user: $this->admin)->assertOk();
    rpGet($this, 'reports_agents', user: $this->admin)->assertOk();
    rpGet($this, 'reports_proposals', user: $this->anna)->assertForbidden();
    rpGet($this, 'reports_agents', user: $this->anna)->assertForbidden();
});
