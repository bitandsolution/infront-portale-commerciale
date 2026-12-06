<?php

use App\Domain\Content\Actions\SetClubKpis;
use App\Domain\Content\Data\KpiInput;
use App\Domain\Documents\Contracts\RendersPdf;
use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Layouts\ClubKpisLayout;
use App\Domain\Documents\Layouts\DigitalClubLayout;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentLayout;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Enums\SlideDocumentType;
use App\Models\Client;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CompetitionSeason;
use App\Models\Document;
use App\Models\KpiDefinition;
use App\Models\PartnershipCapacity;
use App\Models\PartnershipPrice;
use App\Models\PartnershipTier;
use App\Models\PriceList;
use App\Models\Proposal;
use App\Models\Season;
use App\Models\Slide;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Documents\DocumentNumbers;
use App\Support\Documents\SampleDeck;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\FakePdfRenderer;

/*
| KPI of the club and digital club (layout-dinamici §4.6, §4.7; M09 F-03, CA7; M08 CA7; D-250, D-516,
| D-517, D-520; slice F7-04): slides of the club for the club document, from the KPI in force of the
| snapshot; the six KPI on the 3 × 2 grid in the colour of the club with the note of the sources, and
| the digital figures with the total of the digital fanbase (social networks and digital users, DEM
| contacts excluded). The queue is synchronous and the renderer is FakePdfRenderer; the drawing is
| checked by the visual regression (tests/Pdf).
*/

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
    $this->travelTo(Carbon::parse('2027-05-24 10:00', 'Europe/Rome'));
    $this->seed(SystemDataSeeder::class);

    $this->season = Season::query()->where('code', '2027-28')->first() ?? Season::factory()->forYear(2027)->create();
    $this->priceList = PriceList::factory()->published()->create(['season_id' => $this->season->id]);
    $this->edition = CompetitionSeason::factory()->create(['season_id' => $this->season->id, 'standard_home_matches' => 19]);
    $this->tier = PartnershipTier::query()->where('code', 'TOP')->firstOrFail();
    $this->lazio = Club::factory()->infront()->create([
        'name' => 'SS Lazio',
        'code' => 'LAZIO',
        'short_name' => 'Lazio',
        'primary_color' => '#87D8F7',
        'logo_file_id' => storeTestFile(FilePurpose::ClubLogo, null, null, 'logo.png')->id,
    ]);
    ClubEnrollment::query()->create(['competition_season_id' => $this->edition->id, 'club_id' => $this->lazio->id]);
    PartnershipPrice::query()->create(['price_list_id' => $this->priceList->id, 'club_id' => $this->lazio->id, 'partnership_tier_id' => $this->tier->id, 'season_price' => '155680.00']);
    PartnershipCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->lazio->id, 'partnership_tier_id' => $this->tier->id, 'is_enabled' => true, 'quantity' => 2]);
    $this->agent = User::factory()->agent()->create();
    $this->admin = User::factory()->admin()->create();

    $club = fn () => Slide::factory()->forSeason($this->season)->forClub($this->lazio);
    $club()->section('INTRO')->layout(DocumentLayout::Cover)->create(['title' => 'Copertina Lazio']);
    $club()->section('RECAP')->layout(DocumentLayout::ClubRecap)->document(SlideDocumentType::Club)->create(['title' => 'Recap Lazio']);
    $club()->section('CLOSING')->create(['title' => 'Contatti Lazio']);
});

/**
 * @param  array<string, array{int, string, string}>  $values  KPI code → value, source, period
 */
function cklKpis(Season $season, Club $club, array $values): void
{
    $inputs = [];

    foreach ($values as $code => [$value, $source, $period]) {
        $inputs[] = new KpiInput((int) KpiDefinition::query()->where('code', $code)->value('id'), $value, $source, $period);
    }

    app(SetClubKpis::class)->handle($season, $club, $inputs, User::factory()->manager()->create());
}

/** A group with the tier TOP on the Lazio only, sent for approval and approved: a club document. */
function cklApprovedGroup(object $test): Proposal
{
    $client = Client::factory()->ownedBy($test->agent)->create(['company_name' => 'Caffè Rossi S.p.A.']);
    $test->actingAs($test->agent)->post(route('proposals.store'), ['client_id' => $client->id]);
    $proposal = Proposal::query()->where('client_id', $client->id)->latest('id')->firstOrFail();
    $version = $proposal->workingVersion;

    $test->actingAs($test->agent)
        ->from(route('proposals.edit', ['proposal' => $proposal, 'passo' => 4]))
        ->put(route('proposals.update', $proposal), [
            'lock_version' => $proposal->lock_version,
            'client_id' => $proposal->client_id,
            'season_id' => $proposal->season_id,
            'starts_on' => $version?->starts_on?->toDateString(),
            'ends_on' => $version?->ends_on?->toDateString(),
            'clubs' => [[
                'club_id' => $test->lazio->id,
                'partnership_tier_id' => $test->tier->id,
                'led_format_id' => null,
                'led_seconds' => 0,
                'seats' => [],
            ]],
        ])
        ->assertSessionHasNoErrors();

    $test->actingAs($test->agent)->post(route('proposals.groups.submit', $proposal->proposal_group_id))->assertSessionHasNoErrors();
    $test->actingAs($test->admin)->post(route('proposals.groups.approve', $proposal->proposal_group_id))->assertSessionHasNoErrors();

    return $proposal->refresh();
}

/**
 * @return list<LayoutPage>
 */
function cklPages(DocumentLayout $layout): array
{
    $renderer = app(RendersPdf::class);
    assert($renderer instanceof FakePdfRenderer);

    return array_values(array_filter(
        $renderer->rendered[0]['pages'] ?? [],
        fn ($page): bool => $page instanceof LayoutPage && $page->layout === $layout,
    ));
}

it('M09 F-03, M08 CA7: the KPI of the club come from the KPI in force, in the colour of the club, with the note of the sources', function () {
    Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('CLUB', 20)->layout(DocumentLayout::ClubKpis)->document(SlideDocumentType::Club)->create(['title' => 'KPI Lazio']);
    cklKpis($this->season, $this->lazio, [
        'FANBASE_ITALY' => [1_800_000, 'Ricerca di mercato', '2026'],
        'AVERAGE_MATCH_FANS' => [42_000, 'Lega Serie A', 'Stagione 2026-27'],
        'ANNUAL_ATTENDANCE' => [790_000, 'Lega Serie A', 'Stagione 2026-27'],
        'SEASON_TICKETS' => [30_000, 'Dati del club', 'Stagione 2026-27'],
    ]);

    $proposal = cklApprovedGroup($this);
    $document = Document::query()->where('proposal_group_id', $proposal->proposal_group_id)->whereNull('superseded_at')->sole();
    [$page] = cklPages(DocumentLayout::ClubKpis);

    expect($document->status)->toBe(DocumentStatus::Ready)
        ->and($document->document_type)->toBe(DocumentType::Club)
        // Audience and broadcasts without a value: "n.d." (D-520).
        ->and($page->data['values'])->toBe([
            DocumentNumbers::kpi(1_800_000), DocumentNumbers::kpi(42_000), DocumentNumbers::kpi(790_000),
            'n.d.', 'n.d.', DocumentNumbers::kpi(30_000),
        ])
        ->and($page->data['values'][0])->toBe('1,8 mln')
        // Every source and period once, in the order of the grid (D-203).
        ->and($page->data['note'])->toBe('Fonti: Ricerca di mercato (2026) · Lega Serie A (Stagione 2026-27) · Dati del club (Stagione 2026-27)')
        // The colour of the club by default (D-250).
        ->and($page->data['accentColor'])->toBe('#87D8F7')
        ->and($page->data['textColor'])->toBe(ClubKpisLayout::NOTE_COLOR);
});

it('D-517, D-520: the digital club sums the social networks and the digital users, without the DEM contacts', function () {
    Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('CLUB', 30)->layout(DocumentLayout::DigitalClub)->document(SlideDocumentType::Club)
        ->create(['title' => 'Digital Lazio', 'layout_options' => ['accent_color' => '#003876', 'text_color' => '#111111']]);
    cklKpis($this->season, $this->lazio, [
        'FACEBOOK_FOLLOWERS' => [1_500_000, 'Meta', 'Novembre 2026'],
        'INSTAGRAM_FOLLOWERS' => [1_900_000, 'Meta', 'Novembre 2026'],
        'YOUTUBE_FOLLOWERS' => [350_000, 'YouTube', 'Novembre 2026'],
        'TIKTOK_FOLLOWERS' => [900_000, 'TikTok', 'Novembre 2026'],
        'DIGITAL_USERS' => [450_000, 'Dati del club', 'Stagione 2026-27'],
        'DEM_CONTACTS' => [180_000, 'Dati del club', 'Stagione 2026-27'],
    ]);

    cklApprovedGroup($this);
    [$page] = cklPages(DocumentLayout::DigitalClub);

    // 1,500,000 + 1,900,000 + 350,000 + 900,000 + 450,000 = 5,100,000; X missing, DEM excluded.
    expect($page->data['social'])->toBe(['1,5 mln', '1,9 mln', 'n.d.', DocumentNumbers::kpi(350_000), DocumentNumbers::kpi(900_000)])
        ->and($page->data['users'])->toBe(DocumentNumbers::kpi(450_000))
        ->and($page->data['dem'])->toBe(DocumentNumbers::kpi(180_000))
        ->and($page->data['total'])->toBe(DocumentNumbers::kpi(5_100_000))
        ->and($page->data['accentColor'])->toBe('#003876')
        ->and($page->data['textColor'])->toBe('#111111');

    expect(DigitalClubLayout::total(['DEM_CONTACTS' => 100]))->toBeNull()
        ->and(DigitalClubLayout::total(['X_FOLLOWERS' => 638, 'DEM_CONTACTS' => 100]))->toBe(638)
        ->and(DigitalClubLayout::page('/sfondo.png', [], 'n.d.')->data['total'])->toBe('n.d.');
});

it('layout §4.6, §4.7: values centred on the standard grid, the note at the foot of the page', function () {
    $fitter = app(TextFitter::class);
    $asset = fn (string $path): string => $path;

    $kpis = ClubKpisLayout::viewData(ClubKpisLayout::page('/sfondo.png', SampleDeck::CLUB_KPI_VALUES, 'Fonti: '.SampleDeck::CLUB_KPI_SOURCES, 'n.d.', '#87D8F7')->data, $fitter, $asset);
    $values = array_values(array_filter($kpis['texts'], fn (array $text): bool => $text['weight'] === 900));
    $note = array_values(array_filter($kpis['texts'], fn (array $text): bool => $text['weight'] === 400));

    expect($values)->toHaveCount(6)
        ->and(array_map(fn (array $text): array => [$text['left'], $text['top']], $values))->toBe([[140, 379], [710, 379], [1280, 379], [140, 719], [710, 719], [1280, 719]])
        ->and($values[0])->toMatchArray(['width' => 500, 'align' => 'center', 'color' => '#87D8F7'])
        ->and($note)->toHaveCount(1)
        ->and($note[0])->toMatchArray(['left' => 75, 'top' => 1000, 'width' => 1770, 'color' => ClubKpisLayout::NOTE_COLOR]);

    $digital = DigitalClubLayout::viewData(DigitalClubLayout::page('/sfondo.png', SampleDeck::DIGITAL_CLUB_VALUES, 'n.d.')->data, $fitter, $asset);
    $lefts = array_column($digital['texts'], 'left');

    expect($digital['texts'])->toHaveCount(8)
        ->and(array_slice($lefts, 0, 5))->toBe([960, 1120, 1280, 1440, 1600])
        ->and(array_slice($lefts, 5))->toBe([208, 208, 170])
        ->and($digital['texts'][7])->toMatchArray(['weight' => 900, 'width' => 1595]);

    expect(ClubKpisLayout::sources([['source' => 'Nielsen', 'period' => '2026'], ['source' => 'Nielsen', 'period' => '2026'], ['source' => 'Club', 'period' => '']]))->toBe('Nielsen (2026) · Club');
});

it('D-512, F7-04: the preview of the KPI of the club and of the digital club uses sample data and the colour of the club', function () {
    $kpis = Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('CLUB', 20)->layout(DocumentLayout::ClubKpis)->document(SlideDocumentType::Club)->create();
    $digital = Slide::factory()->forSeason($this->season)->forClub($this->lazio)->section('CLUB', 30)->layout(DocumentLayout::DigitalClub)->document(SlideDocumentType::Club)->create();

    $this->actingAs($this->admin)->get(route('content.slides.preview', $kpis))->assertOk();
    $this->actingAs($this->admin)->get(route('content.slides.preview', ['slide' => $digital, 'layout_options' => ['accent_color' => '#111111']]))->assertOk();

    $renderer = app(RendersPdf::class);
    assert($renderer instanceof FakePdfRenderer);
    [$first, $second] = $renderer->screenshots;
    assert($first instanceof LayoutPage && $second instanceof LayoutPage);

    expect($first->layout)->toBe(DocumentLayout::ClubKpis)
        ->and($first->data['values'])->toHaveCount(6)
        ->and($first->data['accentColor'])->toBe('#87D8F7')
        ->and($first->data['note'])->toBe('Fonti: '.SampleDeck::CLUB_KPI_SOURCES)
        ->and($second->layout)->toBe(DocumentLayout::DigitalClub)
        ->and($second->data['accentColor'])->toBe('#111111');
});
