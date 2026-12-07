<?php

use App\Domain\Sports\Services\CurrentSeason;
use App\Enums\DocumentStatus;
use App\Enums\ProposalStatus;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CompetitionSeason;
use App\Models\Document;
use App\Models\InventoryCommitment;
use App\Models\InventoryPool;
use App\Models\LedFormat;
use App\Models\LedPrice;
use App\Models\PoolCapacity;
use App\Models\PriceList;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\Season;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Dashboard by role (D-161, D-526; F8-06) on the season of the top bar: the agent sees R-06 (the
| tiles of R-01 on the own proposals, the last 5 changed, "Nuova proposta"); admin and manager the
| tiles of every proposal, the first 5 groups "Da approvare" with their number and the warnings
| with the page that solves them. The route is already in the route × role matrix (every role 200).
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Europe/Rome'));
    $this->seed(SystemDataSeeder::class);
    $this->season = Season::factory()->forYear(2027)->create();
    $this->admin = User::factory()->admin()->create();
    $this->manager = User::factory()->manager()->create();
    $this->anna = User::factory()->agent()->create(['first_name' => 'Anna', 'last_name' => 'Verdi']);
    $this->luca = User::factory()->agent()->create(['first_name' => 'Luca', 'last_name' => 'Neri']);
});

/**
 * A group with one variant per status, every variant with a version of $list; approved and
 * cancelled variants frozen.
 *
 * @param  list<ProposalStatus>  $statuses
 */
function dbGroup(object $test, User $agent, array $statuses, string $list = '10000.00', string $at = '2027-07-01 10:00', ?Season $season = null): ProposalGroup
{
    $test->travelTo(Carbon::parse($at, 'Europe/Rome'));
    $group = null;

    foreach ($statuses as $index => $status) {
        $proposal = Proposal::factory()->ownedBy($agent)->create(array_filter([
            'season_id' => ($season ?? $test->season)->id,
            'variant_letter' => chr(65 + $index),
            'proposal_group_id' => $group?->id,
            'client_id' => $group?->client_id,
        ], fn ($value) => $value !== null));
        $group ??= ProposalGroup::query()->findOrFail($proposal->proposal_group_id);
        $frozen = in_array($status, [ProposalStatus::Approved, ProposalStatus::Cancelled], true);
        $version = ProposalVersion::factory()->create(['proposal_id' => $proposal->id, 'list_total' => $list, 'final_total' => $frozen ? $list : null]);

        if ($frozen) {
            $version->forceFill(['number' => 1, 'frozen_at' => now(), 'frozen_by' => $test->admin->id])->save();
        }

        $proposal->forceFill([
            'status' => $status,
            'current_version_id' => $frozen ? $version->id : null,
            'submitted_at' => $status !== ProposalStatus::Draft ? now() : null,
            'decided_at' => in_array($status, [ProposalStatus::Approved, ProposalStatus::Rejected, ProposalStatus::Cancelled], true) ? now() : null,
            'decided_by' => in_array($status, [ProposalStatus::Approved, ProposalStatus::Rejected, ProposalStatus::Cancelled], true) ? $test->admin->id : null,
            'cancelled_at' => $status === ProposalStatus::Cancelled ? now() : null,
            'cancelled_by' => $status === ProposalStatus::Cancelled ? $test->admin->id : null,
        ])->save();
    }

    $test->travelTo(Carbon::parse('2027-09-15 10:00', 'Europe/Rome'));

    /** @var ProposalGroup $group */
    return $group;
}

function dbGet(object $test, User $user, bool $withSeason = true): TestResponse
{
    $request = $test->actingAs($user);

    if ($withSeason) {
        $request = $request->withSession([CurrentSeason::SESSION_KEY => $test->season->id]);
    }

    return $request->get(route('pages.dashboard'));
}

/**
 * An Infront club enrolled in the season with a LED price on a published list, so that it is in
 * the inventory grid and in the completeness check.
 */
function dbClub(object $test, string $name): Club
{
    $test->edition ??= CompetitionSeason::factory()->for($test->season)->create();
    $test->priceList ??= PriceList::factory()->published()->create(['season_id' => $test->season->id]);
    $club = Club::factory()->infront()->create(['name' => $name]);
    ClubEnrollment::query()->create(['competition_season_id' => $test->edition->id, 'club_id' => $club->id]);
    LedPrice::query()->create([
        'price_list_id' => $test->priceList->id,
        'club_id' => $club->id,
        'led_format_id' => LedFormat::query()->where('code', 'FILA_1')->value('id'),
        'unit_price' => '1000.00',
    ]);

    return $club;
}

it('D-526, R-06: the agent sees the tiles of the own proposals only, the last 5 changed and "Nuova proposta"', function () {
    dbGroup($this, $this->anna, [ProposalStatus::Approved], '155680.00', '2027-07-01 10:00');
    dbGroup($this, $this->anna, [ProposalStatus::Rejected], '40000.00', '2027-07-02 10:00');
    foreach (range(3, 7) as $day) {
        dbGroup($this, $this->anna, [ProposalStatus::Draft], '20000.00', "2027-07-0{$day} 10:00");
    }
    dbGroup($this, $this->luca, [ProposalStatus::Approved], '999999.00', '2027-07-20 10:00');
    dbGroup($this, $this->anna, [ProposalStatus::Draft], '1.00', '2027-07-21 10:00', Season::factory()->forYear(2028)->create());

    $response = dbGet($this, $this->anna)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('season', '2027-28')
        ->where('personal', true)
        ->where('dashboard.summary.total', 7)
        ->where('dashboard.summary.sold', ['count' => 1, 'list' => '155.680,00', 'final' => '155.680,00', 'discount' => '0,0'])
        ->where('dashboard.summary.approvalRate', '50,0')
        ->has('dashboard.recent', 5)
        ->where('dashboard.mineUrl', route('pages.proposals_mine'))
        ->where('dashboard.newUrl', route('pages.proposals_new'))
        ->missing('dashboard.alerts')
        ->missing('dashboard.pending'));

    $recent = collect($response->viewData('page')['props']['dashboard']['recent']);

    // The last changed first; the proposals of Luca and of another season never appear.
    expect($recent->pluck('listTotal')->unique()->all())->toBe(['20.000,00'])
        ->and($recent->pluck('editUrl')->filter()->count())->toBe(5);
});

it('D-526: admin and manager see every proposal, the first 5 groups to approve, the oldest first, and their number', function () {
    dbGroup($this, $this->anna, [ProposalStatus::Approved], '100000.00', '2027-06-01 10:00');
    foreach (range(1, 6) as $day) {
        dbGroup($this, $day % 2 === 0 ? $this->anna : $this->luca, [ProposalStatus::Submitted, ProposalStatus::Submitted], '30000.00', "2027-08-0{$day} 10:00");
    }
    dbGroup($this, $this->luca, [ProposalStatus::Draft], '5000.00', '2027-08-20 10:00');

    foreach ([$this->admin, $this->manager] as $user) {
        $response = dbGet($this, $user)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('personal', false)
            ->where('dashboard.summary.total', 8)
            ->where('dashboard.summary.sold.final', '100.000,00')
            ->has('dashboard.pending', 5)
            ->where('dashboard.pendingCount', 6)
            ->where('dashboard.pendingUrl', route('pages.proposals_pending'))
            ->where('dashboard.reportUrl', route('pages.reports_proposals'))
            // No club in the season and no slide in the library: only the network lacks its slides.
            ->where('dashboard.alerts', [
                ['kind' => 'missing_slides', 'message' => '1 documento senza copertina, recap o chiusura nella libreria', 'url' => route('pages.content_slides')],
            ])
            ->missing('dashboard.recent'));

        $pending = collect($response->viewData('page')['props']['dashboard']['pending']);
        $numbers = $pending->pluck('number')->all();
        $sorted = $numbers;
        sort($sorted);

        expect($numbers)->toBe($sorted)
            ->and($pending->first()['variants'])->toBe(2)
            ->and($pending->first()['agent'])->toBe('Luca Neri');
    }
});

it('D-526: the warnings with their number and the page that solves them', function () {
    $lazio = dbClub($this, 'SS Lazio');
    dbClub($this, 'Genoa CFC');
    $row1 = InventoryPool::query()->where('code', 'FILA_1')->firstOrFail();
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $lazio->id, 'inventory_pool_id' => $row1->id, 'is_enabled' => true, 'seconds_per_match' => 60]);
    InventoryCommitment::factory()->forPool($row1, 90)->forced()->create(['season_id' => $this->season->id, 'club_id' => $lazio->id]);

    $group = dbGroup($this, $this->anna, [ProposalStatus::Approved]);
    $proposal = $group->proposals()->firstOrFail();
    Document::query()->create([
        'proposal_group_id' => $group->id,
        'proposal_id' => $proposal->id,
        'proposal_version_id' => $proposal->current_version_id,
        'document_type' => 'club',
        'status' => DocumentStatus::Failed,
        'last_error' => 'Prova',
    ]);

    dbGet($this, $this->manager)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.alerts', [
            ['kind' => 'negative_residuals', 'message' => '1 risorsa di magazzino con il residuo negativo', 'url' => route('pages.reports_inventory')],
            ['kind' => 'missing_kpis', 'message' => '2 club senza tutti i KPI', 'url' => route('pages.content_kpi')],
            ['kind' => 'missing_slides', 'message' => '3 documenti senza copertina, recap o chiusura nella libreria', 'url' => route('pages.content_slides')],
            ['kind' => 'failed_documents', 'message' => '1 proposta con il documento non riuscito', 'url' => route('proposals.groups.show', $group->id)],
        ]));
});

it('D-526, D-293: no warning on the residuals with a method other than the seasonal one', function () {
    $lazio = dbClub($this, 'SS Lazio');
    $row1 = InventoryPool::query()->where('code', 'FILA_1')->firstOrFail();
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $lazio->id, 'inventory_pool_id' => $row1->id, 'is_enabled' => true, 'seconds_per_match' => 60]);
    InventoryCommitment::factory()->forPool($row1, 90)->forced()->create(['season_id' => $this->season->id, 'club_id' => $lazio->id]);
    Setting::query()->where('key', 'availability_method')->firstOrFail()->forceFill(['value' => 'per_match'])->save();

    $alerts = dbGet($this, $this->admin)->viewData('page')['props']['dashboard']['alerts'];

    expect(collect($alerts)->pluck('kind')->all())->not->toContain('negative_residuals');
});

it('D-526: two failed documents lead to the approved proposals', function () {
    foreach ([1, 2] as $day) {
        $group = dbGroup($this, $this->anna, [ProposalStatus::Approved], '1000.00', "2027-07-0{$day} 10:00");
        $proposal = $group->proposals()->firstOrFail();
        Document::query()->create([
            'proposal_group_id' => $group->id,
            'proposal_id' => $proposal->id,
            'proposal_version_id' => $proposal->current_version_id,
            'document_type' => 'club',
            'status' => DocumentStatus::Failed,
        ]);
    }

    $alerts = collect(dbGet($this, $this->admin)->viewData('page')['props']['dashboard']['alerts']);

    expect($alerts->firstWhere('kind', 'failed_documents'))->toBe([
        'kind' => 'failed_documents',
        'message' => '2 proposte con il documento non riuscito',
        'url' => route('pages.proposals_all', ['stato' => 'approved']),
    ]);
});

it('D-526: without a season of the top bar, an empty state for every role', function () {
    Season::query()->delete();

    foreach ([$this->admin, $this->manager, $this->anna] as $user) {
        dbGet($this, $user, false)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('season', null)
            ->where('dashboard', null));
    }
});
