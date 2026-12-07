<?php

use App\Domain\Sports\Services\CurrentSeason;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\Competition;
use App\Models\CompetitionSeason;
use App\Models\HospitalityCapacity;
use App\Models\HospitalityVariant;
use App\Models\InventoryCommitment;
use App\Models\InventoryPool;
use App\Models\PartnershipCapacity;
use App\Models\PartnershipTier;
use App\Models\PoolCapacity;
use App\Models\Proposal;
use App\Models\Season;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| R-04 Occupazione magazzino (M10 §5, FL-03; D-134, D-523; F8-04): every Infront club enrolled in
| the season, capacity, committed and residual of each resource from InventoryAvailability, the
| negative residuals and the forced proposals. The route is in the route × role matrix
| (RouteMatrixTest: admin and manager 200, agent 403).
*/

beforeEach(function () {
    $this->seed(SystemDataSeeder::class);
    $this->manager = User::factory()->manager()->create();
    $this->season = Season::factory()->open()->create();
    $this->edition = CompetitionSeason::factory()->create([
        'season_id' => $this->season->id,
        'competition_id' => Competition::factory()->create(['name' => 'Serie A'])->id,
    ]);
    $this->lazio = r04Club($this->edition, 'SS Lazio');
    $this->genoa = r04Club($this->edition, 'Genoa CFC');
    $this->row1 = InventoryPool::query()->where('code', 'FILA_1')->firstOrFail();
    $this->row2 = InventoryPool::query()->where('code', 'FILA_2')->firstOrFail();
    $this->tier = PartnershipTier::query()->where('is_active', true)->where('is_free_package', false)->orderBy('sort_order')->firstOrFail();
    $this->variant = HospitalityVariant::query()->where('is_active', true)->orderBy('sort_order')->firstOrFail();
});

function r04Club(CompetitionSeason $edition, string $name): Club
{
    $club = Club::factory()->infront()->create(['name' => $name]);
    ClubEnrollment::query()->create(['competition_season_id' => $edition->id, 'club_id' => $club->id]);

    return $club;
}

function r04Get(object $test, ?User $user = null): TestResponse
{
    return $test->actingAs($user ?? $test->manager)
        ->withSession([CurrentSeason::SESSION_KEY => $test->season->id])
        ->get(route('pages.reports_inventory'));
}

/**
 * @return array<string, mixed>
 */
function r04Group(TestResponse $response, string $resource): array
{
    $groups = $response->viewData('page')['props']['report']['groups'];

    return collect($groups)->firstWhere('resource', $resource);
}

it('R-04, D-523: capacity, committed and residual of every resource of every club, not managed resources marked', function () {
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id, 'inventory_pool_id' => $this->row1->id, 'is_enabled' => true, 'seconds_per_match' => 1800]);
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id, 'inventory_pool_id' => $this->row2->id, 'is_enabled' => false, 'seconds_per_match' => 600]);
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->genoa->id, 'inventory_pool_id' => $this->row1->id, 'is_enabled' => true, 'seconds_per_match' => 600]);
    PartnershipCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id, 'partnership_tier_id' => $this->tier->id, 'is_enabled' => true, 'quantity' => 3]);
    HospitalityCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id, 'hospitality_variant_id' => $this->variant->id, 'is_enabled' => true, 'seats' => 10]);
    InventoryCommitment::factory()->forPool($this->row1, 90)->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id]);
    InventoryCommitment::factory()->forPool($this->row1, 60)->create(['season_id' => $this->season->id, 'club_id' => $this->genoa->id]);
    InventoryCommitment::factory()->forTier($this->tier)->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id]);
    InventoryCommitment::factory()->forVariant($this->variant, 4)->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id]);

    $response = r04Get($this)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Inventory')
        ->where('season', $this->season->code)
        ->where('error', null)
        ->where('availabilityUrl', route('pages.inventory_availability'))
        ->where('report.rows.0.name', 'Genoa CFC')
        ->where('report.rows.1.name', 'SS Lazio')
        ->where('report.rows.1.forced', []));

    $pools = r04Group($response, 'pool');
    $row1 = collect($pools['columns'])->search(fn ($column) => $column['id'] === $this->row1->id);
    $row2 = collect($pools['columns'])->search(fn ($column) => $column['id'] === $this->row2->id);
    [$genoa, $lazio] = $response->viewData('page')['props']['report']['rows'];

    expect($lazio['cells']['pool'][$row1])->toBe(['state' => 'managed', 'remaining' => '28′30″', 'committed' => '1′30″', 'capacity' => '30′00″', 'negative' => false, 'overCapacity' => false])
        ->and($lazio['cells']['pool'][$row2])->toBe(['state' => 'not_managed', 'remaining' => null, 'committed' => null, 'capacity' => null, 'negative' => false, 'overCapacity' => false])
        ->and($lazio['cells']['partnership'][0])->toBe(['state' => 'managed', 'remaining' => '2', 'committed' => '1', 'capacity' => '3', 'negative' => false, 'overCapacity' => false])
        ->and($lazio['cells']['hospitality'][0])->toBe(['state' => 'managed', 'remaining' => '6', 'committed' => '4', 'capacity' => '10', 'negative' => false, 'overCapacity' => false])
        ->and($genoa['cells']['partnership'][0]['state'])->toBe('not_configured')
        // Totals of the managed resources only: 30′ + 10′ capacity, 1′30″ + 1′ committed.
        ->and($pools['totals'][$row1])->toBe(['remaining' => '37′30″', 'committed' => '2′30″', 'capacity' => '40′00″', 'negative' => false])
        ->and($pools['totals'][$row2])->toBeNull();
});

it('R-04, D-523, D-070: negative residuals marked, "oltre la capacità" with forced commitments, forced proposals listed with their link', function () {
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id, 'inventory_pool_id' => $this->row1->id, 'is_enabled' => true, 'seconds_per_match' => 60]);
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->genoa->id, 'inventory_pool_id' => $this->row1->id, 'is_enabled' => true, 'seconds_per_match' => 60]);
    $forced = InventoryCommitment::factory()->forPool($this->row1, 90)->forced()->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id]);
    // Genoa: capacity reduced under the committed, no forcing.
    InventoryCommitment::factory()->forPool($this->row1, 90)->create(['season_id' => $this->season->id, 'club_id' => $this->genoa->id]);
    $proposal = Proposal::query()->findOrFail($forced->proposal_id);

    $response = r04Get($this)->assertOk();
    $index = collect(r04Group($response, 'pool')['columns'])->search(fn ($column) => $column['id'] === $this->row1->id);
    [$genoa, $lazio] = $response->viewData('page')['props']['report']['rows'];

    expect($lazio['cells']['pool'][$index])->toMatchArray(['remaining' => '−0′30″', 'negative' => true, 'overCapacity' => true])
        ->and($lazio['forced'])->toBe([['number' => $proposal->number, 'url' => route('proposals.groups.show', $proposal->proposal_group_id)]])
        ->and($genoa['cells']['pool'][$index])->toMatchArray(['remaining' => '−0′30″', 'negative' => true, 'overCapacity' => false])
        ->and($genoa['forced'])->toBe([])
        ->and(r04Group($response, 'pool')['totals'][$index])->toBe(['remaining' => '−1′00″', 'committed' => '3′00″', 'capacity' => '2′00″', 'negative' => true]);
});

it('R-04: a season without enrolled clubs gives no rows', function () {
    $empty = Season::factory()->forYear(2031)->create();

    $this->actingAs($this->manager)->withSession([CurrentSeason::SESSION_KEY => $empty->id])
        ->get(route('pages.reports_inventory'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.rows', []));
});

it('D-293: with the availability method "per partita" the report is refused with its message', function () {
    Setting::query()->where('key', 'availability_method')->firstOrFail()->forceFill(['value' => 'per_match'])->save();

    r04Get($this)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('report', null)
        ->where('error', fn ($error) => is_string($error) && $error !== ''));
});
