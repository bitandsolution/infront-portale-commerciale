<?php

use App\Domain\Content\Actions\SetClubKpis;
use App\Domain\Content\Data\ClubFacts;
use App\Domain\Content\Data\CompletenessRow;
use App\Domain\Content\Data\CompositionInput;
use App\Domain\Content\Data\KpiInput;
use App\Domain\Content\Data\VariantFacts;
use App\Domain\Content\Services\ContentCompleteness;
use App\Domain\Content\Services\DocumentComposer;
use App\Enums\DocumentLayout;
use App\Enums\SlideConditionType;
use App\Enums\SlideDocumentType;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CompetitionSeason;
use App\Models\HospitalityPrice;
use App\Models\HospitalityVariant;
use App\Models\KpiDefinition;
use App\Models\LedFormat;
use App\Models\LedPrice;
use App\Models\PartnershipPrice;
use App\Models\PartnershipTier;
use App\Models\PriceList;
use App\Models\Season;
use App\Models\Slide;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Navigation\PortalPages;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Completeness check of the contents of a season (M08 F-09, §10; D-405, D-489, D-504…D-508; slice
| F6-04): ContentCompleteness for the panel "Completezza" of the slide library, and the tiers and
| formats of a composition without a slide that covers them (DocumentComposer). The warnings never
| block a document.
*/

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
    $this->travelTo(Carbon::parse('2027-05-24 10:00', 'Europe/Rome'));
    $this->seed(SystemDataSeeder::class);

    $this->season = Season::factory()->create();
    $this->league = CompetitionSeason::factory()->for($this->season)->create();
    $this->league->competition->update(['tier' => 1]);
    $this->priceList = PriceList::factory()->published()->create(['season_id' => $this->season->id]);
    $this->lazio = ccClub($this, 'SS Lazio');
});

function ccClub(object $test, string $name): Club
{
    $club = Club::factory()->infront()->create(['name' => $name]);
    ClubEnrollment::query()->create(['competition_season_id' => $test->league->id, 'club_id' => $club->id]);

    return $club;
}

function ccTierPrice(PriceList $priceList, Club $club, string $code): void
{
    PartnershipPrice::query()->create([
        'price_list_id' => $priceList->id,
        'club_id' => $club->id,
        'partnership_tier_id' => PartnershipTier::query()->where('code', $code)->value('id'),
        'season_price' => '100000.00',
    ]);
}

function ccFormatPrice(PriceList $priceList, Club $club, string $code): void
{
    LedPrice::query()->create([
        'price_list_id' => $priceList->id,
        'club_id' => $club->id,
        'led_format_id' => LedFormat::query()->where('code', $code)->value('id'),
        'unit_price' => '1000.00',
    ]);
}

/** Cover, recap and closing of the club document of a club. */
function ccClubSystemSlides(Season $season, Club $club): void
{
    Slide::factory()->forSeason($season)->forClub($club)->section('INTRO')->layout(DocumentLayout::Cover)->create();
    Slide::factory()->forSeason($season)->forClub($club)->section('RECAP')->layout(DocumentLayout::ClubRecap)->document(SlideDocumentType::Club)->create();
    Slide::factory()->forSeason($season)->forClub($club)->section('CLOSING')->create();
}

/** Every active KPI of a club, saved now. */
function ccAllKpis(Season $season, Club $club): void
{
    $inputs = KpiDefinition::query()->activeOrdered()->get()
        ->map(fn (KpiDefinition $definition): KpiInput => new KpiInput($definition->id, 1_000, 'Nielsen', 'Stagione 2026-27'))
        ->all();

    app(SetClubKpis::class)->handle($season, $club, array_values($inputs), User::factory()->manager()->create());
}

function ccRow(object $test, Club $club): CompletenessRow
{
    $rows = app(ContentCompleteness::class)->forSeason($test->season)->clubs;

    foreach ($rows as $row) {
        if ($row->club?->id === $club->id) {
            return $row;
        }
    }

    throw new RuntimeException('Club not in the completeness check.');
}

it('D-504: a club is checked with a price in the list, also in draft; without any price it is not sellable', function () {
    // A season of its own, with the price list still in draft.
    $this->season = Season::factory()->create();
    $this->league = CompetitionSeason::factory()->for($this->season)->create();
    $this->priceList = PriceList::factory()->create(['season_id' => $this->season->id]);
    $this->lazio = ccClub($this, 'SS Lazio');
    $roma = ccClub($this, 'AS Roma');
    $napoli = ccClub($this, 'US Napoli');
    ccTierPrice($this->priceList, $this->lazio, 'TOP');
    HospitalityPrice::query()->create([
        'price_list_id' => $this->priceList->id,
        'club_id' => $napoli->id,
        'hospitality_variant_id' => HospitalityVariant::query()->where('code', 'PREMIUM')->value('id'),
        'seat_price' => '500.00',
    ]);

    $completeness = app(ContentCompleteness::class)->forSeason($this->season);

    expect($completeness->hasPriceList)->toBeTrue()
        ->and(array_map(fn (CompletenessRow $row): ?string => $row->club?->name, $completeness->clubs))->toBe(['SS Lazio', 'US Napoli'])
        ->and(collect($completeness->clubs)->contains(fn (CompletenessRow $row): bool => $row->club?->id === $roma->id))->toBeFalse()
        ->and(ccRow($this, $this->lazio)->uncoveredTiers)->toBe(['Top']);
});

it('D-504: without a price list every enrolled Infront club is checked, only for KPI and mandatory slides', function () {
    // A season of its own, without a price list.
    $this->season = Season::factory()->create();
    $this->league = CompetitionSeason::factory()->for($this->season)->create();
    $this->lazio = ccClub($this, 'SS Lazio');
    $roma = ccClub($this, 'AS Roma');
    Club::factory()->create(['name' => 'Non Infront']);

    $completeness = app(ContentCompleteness::class)->forSeason($this->season);

    expect($completeness->hasPriceList)->toBeFalse()
        ->and(array_map(fn (CompletenessRow $row): ?string => $row->club?->name, $completeness->clubs))->toBe(['AS Roma', 'SS Lazio'])
        ->and(ccRow($this, $roma)->missingSlides)->toBe([CompletenessRow::COVER, CompletenessRow::RECAP, CompletenessRow::CLOSING])
        ->and(ccRow($this, $roma)->uncoveredTiers)->toBe([])
        ->and(ccRow($this, $roma)->uncoveredFormats)->toBe([]);
});

it('D-505: tiers and formats with a price are checked whatever their availability, never the Libera', function () {
    // No capacity at all: the options are "not managed", they still need a slide.
    ccTierPrice($this->priceList, $this->lazio, 'PREMIUM');
    ccTierPrice($this->priceList, $this->lazio, 'TOP');
    ccFormatPrice($this->priceList, $this->lazio, 'DOMINATION');
    ccFormatPrice($this->priceList, $this->lazio, 'JUMBO');

    $row = ccRow($this, $this->lazio);

    expect($row->uncoveredTiers)->toBe(['Top', 'Premium'])
        ->and($row->uncoveredFormats)->toBe(['Jumbo', 'Domination']);
});

it('D-506: only an active slide of the club with the explicit condition covers a tier or a format', function () {
    $roma = ccClub($this, 'AS Roma');
    ccTierPrice($this->priceList, $this->lazio, 'TOP');
    ccTierPrice($this->priceList, $this->lazio, 'PREMIUM');
    ccTierPrice($this->priceList, $this->lazio, 'OFFICIAL');
    ccFormatPrice($this->priceList, $this->lazio, 'DOMINATION');
    ccFormatPrice($this->priceList, $this->lazio, 'JUMBO');

    $club = fn () => Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('BENEFIT');
    // Covers Top, whatever its other conditions.
    $club()->document(SlideDocumentType::Club)->withCondition(SlideConditionType::PartnershipTier, 'TOP')
        ->withCondition(SlideConditionType::HasHospitality, 'true')->create();
    // Covers Domination (type "both").
    $club()->withCondition(SlideConditionType::LedFormat, 'DOMINATION')->create();
    // Not enough: "Partnership presente", "LED presente".
    $club()->withCondition(SlideConditionType::HasPartnership, 'true')->create();
    $club()->withCondition(SlideConditionType::HasLed, 'true')->create();
    // Not counted: inactive, network document only, another club, Infront.
    $club()->inactive()->withCondition(SlideConditionType::PartnershipTier, 'PREMIUM')->create();
    $club()->document(SlideDocumentType::Network)->withCondition(SlideConditionType::PartnershipTier, 'OFFICIAL')->create();
    Slide::factory()->forSeason($this->season)->forClub($roma)->withCondition(SlideConditionType::LedFormat, 'JUMBO')->create();
    Slide::factory()->forSeason($this->season)->withCondition(SlideConditionType::LedFormat, 'JUMBO')->create();

    $row = ccRow($this, $this->lazio);

    expect($row->uncoveredTiers)->toBe(['Premium', 'Official'])
        ->and($row->uncoveredFormats)->toBe(['Jumbo']);
});

it('D-506: the network checks the Infront slides on the tiers and formats of all the sellable clubs', function () {
    $roma = ccClub($this, 'AS Roma');
    ccTierPrice($this->priceList, $this->lazio, 'TOP');
    ccTierPrice($this->priceList, $roma, 'PREMIUM');
    ccFormatPrice($this->priceList, $roma, 'JUMBO');
    Slide::factory()->forSeason($this->season)->document(SlideDocumentType::Network)->withCondition(SlideConditionType::PartnershipTier, 'TOP')->create();
    // A club slide never covers the network document.
    Slide::factory()->forSeason($this->season)->forClub($roma)->withCondition(SlideConditionType::PartnershipTier, 'PREMIUM')->create();
    // An Infront slide of the club document only does not count.
    Slide::factory()->forSeason($this->season)->document(SlideDocumentType::Club)->withCondition(SlideConditionType::LedFormat, 'JUMBO')->create();

    $network = app(ContentCompleteness::class)->forSeason($this->season)->network;

    expect($network->isNetwork())->toBeTrue()
        ->and($network->uncoveredTiers)->toBe(['Premium'])
        ->and($network->uncoveredFormats)->toBe(['Jumbo'])
        ->and($network->missingKpis)->toBe([])
        ->and($network->kpiTotal)->toBe(0);
});

it('D-405, D-489: the mandatory slides are cover, recap and closing of each document', function () {
    ccTierPrice($this->priceList, $this->lazio, 'TOP');
    Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('INTRO')->layout(DocumentLayout::Cover)->create();
    // A network recap does not serve the club document; an inactive closing does not count.
    Slide::factory()->forSeason($this->season)->section('RECAP')->layout(DocumentLayout::NetworkRecap)->document(SlideDocumentType::Network)->create();
    Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('CLOSING')->inactive()->create();

    $completeness = app(ContentCompleteness::class)->forSeason($this->season);

    expect(ccRow($this, $this->lazio)->missingSlides)->toBe([CompletenessRow::RECAP, CompletenessRow::CLOSING])
        ->and($completeness->network->missingSlides)->toBe([CompletenessRow::COVER, CompletenessRow::CLOSING]);
});

it('D-507: the missing KPI of a club out of 13, and those not updated for more than 6 months', function () {
    ccTierPrice($this->priceList, $this->lazio, 'TOP');

    expect(ccRow($this, $this->lazio)->missingKpis)->toHaveCount(13)
        ->and(ccRow($this, $this->lazio)->kpiTotal)->toBe(13);

    ccAllKpis($this->season, $this->lazio);

    expect(ccRow($this, $this->lazio)->missingKpis)->toBe([])
        ->and(ccRow($this, $this->lazio)->staleKpis)->toBe([]);

    $this->travel(7)->months();

    expect(ccRow($this, $this->lazio)->staleKpis)->toHaveCount(13)
        ->and(ccRow($this, $this->lazio)->staleKpis[0])->toBe(KpiDefinition::query()->activeOrdered()->value('name'));
});

it('F-09: a club with KPI, mandatory slides and a slide for every tier and format is complete', function () {
    ccTierPrice($this->priceList, $this->lazio, 'TOP');
    ccFormatPrice($this->priceList, $this->lazio, 'FILA_1');
    ccClubSystemSlides($this->season, $this->lazio);
    ccAllKpis($this->season, $this->lazio);
    Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('BENEFIT')
        ->withCondition(SlideConditionType::PartnershipTier, 'TOP')->withCondition(SlideConditionType::LedFormat, 'FILA_1')->create();
    ccClub($this, 'AS Roma');
    PartnershipPrice::query()->create([
        'price_list_id' => $this->priceList->id,
        'club_id' => Club::query()->where('name', 'AS Roma')->value('id'),
        'partnership_tier_id' => PartnershipTier::query()->where('code', 'TOP')->value('id'),
        'season_price' => '1.00',
    ]);

    $completeness = app(ContentCompleteness::class)->forSeason($this->season);

    expect(ccRow($this, $this->lazio)->isComplete())->toBeTrue()
        ->and($completeness->completeClubs())->toBe(1)
        ->and(count($completeness->clubs))->toBe(2);
});

it('D-508: admin and manager see the panel "Completezza" in the slide library', function (string $role) {
    ccTierPrice($this->priceList, $this->lazio, 'TOP');

    $this->actingAs(User::factory()->{$role}()->create())
        ->get(PortalPages::url('content_slides'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Content/Slides/Index')
            ->where('completeness.hasPriceList', true)
            ->where('completeness.complete', 0)
            ->where('completeness.total', 1)
            ->has('completeness.rows', 2)
            ->where('completeness.rows.0.name', 'SS Lazio')
            ->where('completeness.rows.0.complete', false)
            ->where('completeness.rows.0.kpiTotal', 13)
            ->has('completeness.rows.0.missingKpis', 13)
            ->where('completeness.rows.0.missingSlides', ['copertina', 'recap', 'chiusura'])
            ->where('completeness.rows.0.uncoveredTiers', ['Top'])
            ->where('completeness.rows.0.kpiUrl', route('content.kpis.edit', $this->lazio))
            ->where('completeness.rows.1.name', 'Documento network (slide Infront)')
            ->where('completeness.rows.1.isNetwork', true)
            ->where('completeness.rows.1.uncoveredTiers', ['Top'])
            ->where('completeness.rows.1.kpiUrl', null));
})->with(['admin', 'manager']);

it('D-506, D-508: the composition lists the tiers and formats without a slide apart from its warnings, never the Libera', function () {
    $roma = ccClub($this, 'AS Roma');
    ccClubSystemSlides($this->season, $this->lazio);
    Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('BENEFIT')
        ->withCondition(SlideConditionType::PartnershipTier, 'PREMIUM')->withCondition(SlideConditionType::HasHospitality, 'true')->create();

    $compose = fn (array $rows) => app(DocumentComposer::class)->compose(new CompositionInput($this->season, [new VariantFacts('A', $rows)]));

    $club = $compose([new ClubFacts($this->lazio->id, 'TOP', true, 'DOMINATION', false, 1)]);

    expect($club->coverageWarnings())->toBe(['SS Lazio: nessuna slide per il livello Top', 'SS Lazio: nessuna slide per il format Domination'])
        ->and($club->warnings)->toBe([]);

    // Premium is covered even if the slide needs hospitality (D-506); the Libera never needs a slide.
    expect($compose([new ClubFacts($this->lazio->id, 'PREMIUM', true, null, false, 1)])->uncovered)->toBe([])
        ->and($compose([new ClubFacts($this->lazio->id, 'LIBERA', false, null, false, 1)])->uncovered)->toBe([]);

    Slide::factory()->forSeason($this->season)->document(SlideDocumentType::Network)->withCondition(SlideConditionType::LedFormat, 'JUMBO')->create();
    $network = $compose([
        new ClubFacts($this->lazio->id, 'TOP', true, 'JUMBO', false, 1),
        new ClubFacts($roma->id, 'TOP', true, 'DOMINATION', false, 1),
    ]);

    expect($network->coverageWarnings())->toBe(['Nessuna slide Infront per il livello Top', 'Nessuna slide Infront per il format Domination']);
});
