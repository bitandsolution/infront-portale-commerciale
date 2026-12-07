<?php

use App\Domain\Sports\Services\CurrentSeason;
use App\Enums\ProposalStatus;
use App\Models\Client;
use App\Models\Club;
use App\Models\CommoditySector;
use App\Models\HospitalityVariant;
use App\Models\LedFormat;
use App\Models\PartnershipTier;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\ProposalVersionClub;
use App\Models\ProposalVersionClubSeat;
use App\Models\Season;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| R-03 Proposte per club and R-05 Clienti per settore (M10 §5, RB-R2, RB-R3; D-130, D-134, D-522;
| F8-03). The proposals are written directly with their frozen versions, as the approval leaves
| them; the routes are in the route × role matrix (RouteMatrixTest: admin and manager 200, agent
| 403).
|
| Season (values of the specifications, D-097: 155.680 € − 15% = 132.328 €):
|   A approved (Alimentare): Lazio Premium + LED 1′30″ + 2 seats Premium, 100.000; Genoa Libera +
|     4 seats Base, 55.680; final 132.328 (variant B "not chosen" never counts)
|   B approved (Automotive): Lazio Gold + LED 1′00″, 100.000
|   C approved with two variants still approved (Automotive): not sold yet
|   D draft (Automotive, same client as B), F rejected (Alimentare), G cancelled (Automotive)
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-09-15 10:00', 'Europe/Rome'));
    $this->season = Season::factory()->forYear(2027)->create();
    $this->admin = User::factory()->admin()->create();
    $this->manager = User::factory()->manager()->create();
    $this->anna = User::factory()->agent()->create();
    $this->lazio = Club::factory()->infront()->create(['name' => 'SS Lazio']);
    $this->genoa = Club::factory()->infront()->create(['name' => 'Genoa CFC']);
    $this->premium = PartnershipTier::factory()->create(['name' => 'Premium', 'sort_order' => 1]);
    $this->gold = PartnershipTier::factory()->create(['name' => 'Gold', 'sort_order' => 2]);
    $this->free = PartnershipTier::factory()->create(['name' => 'Libera', 'sort_order' => 3, 'is_free_package' => true]);
    PartnershipTier::factory()->create(['name' => 'Vecchio', 'is_active' => false]);
    $this->hospPremium = HospitalityVariant::factory()->create(['name' => 'Premium', 'sort_order' => 1]);
    $this->hospBase = HospitalityVariant::factory()->create(['name' => 'Base', 'sort_order' => 2]);
    $this->format = LedFormat::factory()->create();
    $this->food = CommoditySector::factory()->create(['name' => 'Alimentare']);
    $this->cars = CommoditySector::factory()->create(['name' => 'Automotive']);
});

/**
 * A group of variants with its versions; approved, not chosen and cancelled variants are frozen
 * with the sector of the client. Each variant: [status, list, final, rows]; each row: [club,
 * total, tier, LED seconds, seats by hospitality variant].
 *
 * @param  list<array{0: ProposalStatus, 1: string, 2: string|null, 3: list<array{0: Club, 1: string, 2?: PartnershipTier|null, 3?: int|null, 4?: array<int, int>}>}>  $variants
 */
function srGroup(object $test, Client $client, array $variants, string $created = '2027-07-01 10:00', string $approved = '2027-07-10 10:00'): ProposalGroup
{
    $test->travelTo(Carbon::parse($created, 'Europe/Rome'));
    $group = null;

    foreach ($variants as $index => [$status, $list, $final, $rows]) {
        $proposal = Proposal::factory()->ownedBy($test->anna)->create(array_filter([
            'season_id' => $test->season->id,
            'client_id' => $client->id,
            'variant_letter' => chr(65 + $index),
            'proposal_group_id' => $group?->id,
        ], fn ($value) => $value !== null));
        $group ??= ProposalGroup::query()->findOrFail($proposal->proposal_group_id);
        $version = ProposalVersion::factory()->create(['proposal_id' => $proposal->id, 'list_total' => $list, 'final_total' => $final]);

        foreach ($rows as $row) {
            [$club, $total, $tier, $led, $seats] = $row + [2 => null, 3 => null, 4 => []];
            $clubRow = ProposalVersionClub::factory()->create([
                'proposal_version_id' => $version->id,
                'club_id' => $club->id,
                'partnership_tier_id' => $tier?->id,
                'led_format_id' => $led !== null ? $test->format->id : null,
                'led_seconds_per_match' => $led,
                'club_total' => $total,
            ]);

            foreach ($seats as $variantId => $count) {
                ProposalVersionClubSeat::factory()->create(['proposal_version_club_id' => $clubRow->id, 'hospitality_variant_id' => $variantId, 'seats' => $count]);
            }
        }

        $frozen = in_array($status, [ProposalStatus::Approved, ProposalStatus::Cancelled, ProposalStatus::NotChosen], true);

        if ($frozen) {
            $version->forceFill([
                'number' => 1,
                'frozen_at' => Carbon::parse($approved, 'Europe/Rome'),
                'frozen_by' => $test->admin->id,
                'commodity_sector_id' => $client->commodity_sector_id,
            ])->save();
        }

        $decided = $frozen || $status === ProposalStatus::Rejected;
        $proposal->forceFill([
            'status' => $status,
            'current_version_id' => $frozen ? $version->id : null,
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

function srSeason(object $test): void
{
    $client = fn (CommoditySector $sector): Client => Client::factory()->ownedBy($test->anna)->create(['commodity_sector_id' => $sector->id]);
    $test->bakery = $client($test->food);
    $garage = $client($test->cars);

    srGroup($test, $test->bakery, [
        [ProposalStatus::Approved, '155680.00', '132328.00', [
            [$test->lazio, '100000.00', $test->premium, 90, [$test->hospPremium->id => 2]],
            [$test->genoa, '55680.00', $test->free, null, [$test->hospBase->id => 4]],
        ]],
        [ProposalStatus::NotChosen, '999.00', '999.00', [[$test->genoa, '999.00', $test->gold, 300]]],
    ], '2027-06-20 09:00', '2027-07-02 12:00');
    srGroup($test, $garage, [[ProposalStatus::Approved, '100000.00', '100000.00', [[$test->lazio, '100000.00', $test->gold, 60]]]], '2027-07-05 09:00', '2027-08-01 12:00');
    srGroup($test, $client($test->cars), [
        [ProposalStatus::Approved, '50000.00', '50000.00', [[$test->lazio, '50000.00', $test->premium]]],
        [ProposalStatus::Approved, '60000.00', '60000.00', [[$test->lazio, '60000.00', $test->gold]]],
    ]);
    srGroup($test, $garage, [[ProposalStatus::Draft, '20000.00', null, [[$test->lazio, '20000.00', $test->premium]]]], '2027-08-11 09:00');
    srGroup($test, $client($test->food), [[ProposalStatus::Rejected, '40000.00', null, [[$test->genoa, '40000.00', $test->gold]]]]);
    srGroup($test, $client($test->cars), [[ProposalStatus::Cancelled, '70000.00', '70000.00', [[$test->genoa, '70000.00', $test->premium, 120]]]], '2027-06-01 09:00', '2027-06-15 12:00');
}

function srGet(object $test, string $page, array $query = [], ?User $user = null): TestResponse
{
    return $test->actingAs($user ?? $test->manager)
        ->withSession([CurrentSeason::SESSION_KEY => $test->season->id])
        ->get(route('pages.'.$page, $query));
}

it('R-03, D-522: per club the sold value at list price, LED per match, partnerships by tier and seats by variant', function () {
    srSeason($this);

    srGet($this, 'reports_clubs')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Clubs')
        ->where('season', '2027-28')
        ->where('report.clubs.tiers', [
            ['id' => $this->premium->id, 'name' => 'Premium'],
            ['id' => $this->gold->id, 'name' => 'Gold'],
            ['id' => $this->free->id, 'name' => 'Libera'],
        ])
        ->where('report.clubs.variants', [
            ['id' => $this->hospPremium->id, 'name' => 'Premium'],
            ['id' => $this->hospBase->id, 'name' => 'Base'],
        ])
        ->where('report.clubs.rows.0', [
            'id' => $this->lazio->id,
            'name' => 'SS Lazio',
            'proposals' => 2,
            'value' => '200.000,00',
            'led' => '2′30″',
            'tiers' => [1, 1, 0],
            'seats' => [2, 0],
            'url' => route('pages.reports_proposals', ['club' => $this->lazio->id, 'data' => 'creazione']),
        ])
        ->where('report.clubs.rows.1.name', 'Genoa CFC')
        ->where('report.clubs.rows.1.proposals', 1)
        ->where('report.clubs.rows.1.value', '55.680,00')
        ->where('report.clubs.rows.1.led', null)
        ->where('report.clubs.rows.1.tiers', [0, 0, 1])
        ->where('report.clubs.rows.1.seats', [0, 4])
        ->has('report.clubs.rows', 2)
        ->where('report.clubs.total', ['value' => '255.680,00', 'led' => '2′30″', 'tiers' => [1, 1, 1], 'seats' => [2, 4]]));
});

it('R-03, RB-R2: a new version replaces the sold quantities, a sold inactive tier keeps its column', function () {
    $old = PartnershipTier::query()->where('name', 'Vecchio')->firstOrFail();
    $group = srGroup($this, Client::factory()->ownedBy($this->anna)->create(), [
        [ProposalStatus::Approved, '80000.00', '80000.00', [[$this->lazio, '80000.00', $old, 30]]],
    ]);
    $proposal = Proposal::query()->where('proposal_group_id', $group->id)->firstOrFail();
    $second = ProposalVersion::factory()->create(['proposal_id' => $proposal->id, 'list_total' => '90000.00', 'final_total' => '90000.00']);
    ProposalVersionClub::factory()->create(['proposal_version_id' => $second->id, 'club_id' => $this->lazio->id, 'partnership_tier_id' => $old->id, 'led_format_id' => $this->format->id, 'led_seconds_per_match' => 60, 'club_total' => '90000.00']);
    $second->forceFill(['number' => 2, 'frozen_at' => now(), 'frozen_by' => $this->admin->id])->save();
    $proposal->forceFill(['current_version_id' => $second->id])->save();

    srGet($this, 'reports_clubs')->assertInertia(fn (Assert $page) => $page
        ->where('report.clubs.tiers.3', ['id' => $old->id, 'name' => 'Vecchio'])
        ->where('report.clubs.rows.0.value', '90.000,00')
        ->where('report.clubs.rows.0.led', '1′00″')
        ->where('report.clubs.rows.0.tiers', [0, 0, 0, 1]));
});

it('R-03: the club filter lists only that club, the period filter narrows the proposals, nothing sold is an empty list', function () {
    srSeason($this);

    srGet($this, 'reports_clubs', ['club' => $this->genoa->id])->assertInertia(fn (Assert $page) => $page
        ->has('report.clubs.rows', 1)
        ->where('report.clubs.rows.0.name', 'Genoa CFC')
        ->where('report.clubs.total.value', '55.680,00'));

    srGet($this, 'reports_clubs', ['data' => 'approvazione', 'dal' => '2027-07-15'])->assertInertia(fn (Assert $page) => $page
        ->has('report.clubs.rows', 1)
        ->where('report.clubs.rows.0.value', '100.000,00')
        ->where('report.clubs.rows.0.tiers', [0, 1, 0]));

    srGet($this, 'reports_clubs', ['dal' => '2027-12-01'])->assertInertia(fn (Assert $page) => $page
        ->where('report.clubs.rows', [])
        ->where('report.clubs.total', null));
});

it('R-05, D-522: clients, proposals, approved and sold value by sector, with the sector frozen at the approval', function () {
    srSeason($this);
    // The client of A moves to another sector after the approval: A stays in Alimentare.
    $this->bakery->forceFill(['commodity_sector_id' => $this->cars->id])->save();

    srGet($this, 'reports_sectors')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Sectors')
        ->where('report.sectors', [
            ['id' => $this->food->id, 'name' => 'Alimentare', 'active' => true, 'clients' => 2, 'proposals' => 2, 'approved' => 1, 'sold' => 1, 'soldFinal' => '132.328,00', 'share' => '57,0'],
            ['id' => $this->cars->id, 'name' => 'Automotive', 'active' => true, 'clients' => 2, 'proposals' => 3, 'approved' => 2, 'sold' => 1, 'soldFinal' => '100.000,00', 'share' => '43,0'],
        ]));
});

it('R-05, RB-R3: the cancelled proposals only with their filter, never in the sold value', function () {
    srSeason($this);

    srGet($this, 'reports_sectors', ['annullate' => '1'])->assertInertia(fn (Assert $page) => $page
        ->where('report.sectors.1.name', 'Automotive')
        ->where('report.sectors.1.clients', 3)
        ->where('report.sectors.1.proposals', 4)
        ->where('report.sectors.1.soldFinal', '100.000,00'));

    srGet($this, 'reports_sectors', ['stato' => 'draft'])->assertInertia(fn (Assert $page) => $page
        ->where('report.sectors', [
            ['id' => $this->cars->id, 'name' => 'Automotive', 'active' => true, 'clients' => 1, 'proposals' => 1, 'approved' => 0, 'sold' => 0, 'soldFinal' => '0,00', 'share' => null],
        ]));
});

it('M10 §7: a period ending before it starts is refused on R-03 and R-05, without a report', function () {
    foreach (['reports_clubs', 'reports_sectors'] as $page) {
        srGet($this, $page, ['dal' => '2027-09-10', 'al' => '2027-09-01'], $this->admin)->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('report', null)
            ->where('filterErrors.al', 'La data di fine non può essere prima della data di inizio.'));
    }
});
