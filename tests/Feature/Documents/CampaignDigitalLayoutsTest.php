<?php

use App\Domain\Content\Actions\SetClubKpis;
use App\Domain\Content\Data\ClubFacts;
use App\Domain\Content\Data\CompositionInput;
use App\Domain\Content\Data\KpiInput;
use App\Domain\Content\Data\VariantFacts;
use App\Domain\Content\Services\DocumentComposer;
use App\Domain\Documents\Contracts\RendersPdf;
use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Layouts\CampaignKpisLayout;
use App\Domain\Documents\Layouts\DigitalFiguresLayout;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentLayout;
use App\Enums\DocumentStatus;
use App\Enums\FilePurpose;
use App\Enums\SlideConditionType;
use App\Enums\SlideDocumentType;
use App\Models\Client;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CompetitionSeason;
use App\Models\Document;
use App\Models\InventoryPool;
use App\Models\KpiDefinition;
use App\Models\LedFormat;
use App\Models\LedPrice;
use App\Models\PartnershipCapacity;
use App\Models\PartnershipPrice;
use App\Models\PartnershipTier;
use App\Models\PoolCapacity;
use App\Models\PriceList;
use App\Models\Proposal;
use App\Models\Season;
use App\Models\Slide;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Documents\SampleDeck;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\FakePdfRenderer;

/*
| KPI of the campaign and digital key figures (layout-dinamici §4.4, §4.5; M09 F-03, §13; D-036,
| D-251, D-520; slice F7-03): the KPI of the campaign of every variant from its frozen version, only the
| clubs of the competition of the slide condition, with the sentence of the layout texts; the table of
| the five social networks of the clubs, continued every 12 clubs with the totals on the last page, the
| pages counted by the composition. The queue is synchronous and the renderer is FakePdfRenderer; the
| drawing is checked by the visual regression (tests/Pdf).
*/

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
    $this->travelTo(Carbon::parse('2027-05-24 10:00', 'Europe/Rome'));
    $this->seed(SystemDataSeeder::class);

    $this->season = Season::query()->where('code', '2027-28')->first() ?? Season::factory()->forYear(2027)->create();
    $this->priceList = PriceList::factory()->published()->create(['season_id' => $this->season->id]);
    $this->serieA = CompetitionSeason::factory()->create(['season_id' => $this->season->id, 'standard_home_matches' => 19]);
    $this->serieA->competition->update(['tier' => 1]);
    $this->serieB = CompetitionSeason::factory()->create(['season_id' => $this->season->id, 'standard_home_matches' => 21]);
    $this->serieB->competition->update(['tier' => 2]);
    $this->tier = PartnershipTier::query()->where('code', 'TOP')->firstOrFail();
    $this->format = LedFormat::query()->where('code', 'FILA_2')->firstOrFail();
    $this->pool = InventoryPool::query()->where('code', 'FILA_2')->firstOrFail();

    $this->lazio = cdlClub($this, 'SS Lazio', 'LAZIO', $this->serieA);
    $this->roma = cdlClub($this, 'AS Roma', 'ROMA', $this->serieA);
    $this->empoli = cdlClub($this, 'Empoli FC', 'EMPOLI', $this->serieB);
    $this->agent = User::factory()->agent()->create();
    $this->admin = User::factory()->admin()->create();

    Slide::factory()->forSeason($this->season)->section('INTRO')->layout(DocumentLayout::Cover)->create(['title' => 'Copertina network']);
    Slide::factory()->forSeason($this->season)->section('RECAP')->layout(DocumentLayout::NetworkRecap)->document(SlideDocumentType::Network)->create(['title' => 'Recap network']);
    Slide::factory()->forSeason($this->season)->section('CLOSING')->create(['title' => 'Contatti Infront']);
});

/** An Infront club of a competition: TOP at 155,680.00 €, the 2nd row at 1,000.00 € per minute. */
function cdlClub(object $test, string $name, string $code, CompetitionSeason $edition): Club
{
    $club = Club::factory()->infront()->create([
        'name' => $name,
        'code' => $code,
        'short_name' => ucfirst(strtolower($code)),
        'logo_file_id' => storeTestFile(FilePurpose::ClubLogo, null, null, 'logo.png')->id,
    ]);
    ClubEnrollment::query()->create(['competition_season_id' => $edition->id, 'club_id' => $club->id]);
    LedPrice::query()->create(['price_list_id' => $test->priceList->id, 'club_id' => $club->id, 'led_format_id' => $test->format->id, 'unit_price' => '1000.00']);
    PoolCapacity::query()->create(['season_id' => $test->season->id, 'club_id' => $club->id, 'inventory_pool_id' => $test->pool->id, 'is_enabled' => true, 'seconds_per_match' => 600]);
    PartnershipPrice::query()->create(['price_list_id' => $test->priceList->id, 'club_id' => $club->id, 'partnership_tier_id' => $test->tier->id, 'season_price' => '155680.00']);
    PartnershipCapacity::query()->create(['season_id' => $test->season->id, 'club_id' => $club->id, 'partnership_tier_id' => $test->tier->id, 'is_enabled' => true, 'quantity' => 2]);

    return $club;
}

/**
 * @param  array<string, int>  $values  KPI code → value
 */
function cdlKpis(Season $season, Club $club, array $values): void
{
    $inputs = [];

    foreach ($values as $code => $value) {
        $inputs[] = new KpiInput((int) KpiDefinition::query()->where('code', $code)->value('id'), $value, 'Nielsen', 'Stagione 2026-27');
    }

    app(SetClubKpis::class)->handle($season, $club, $inputs, User::factory()->manager()->create());
}

/**
 * A group with the tier TOP and the 2nd row on the clubs given (club id → seconds per match, 0 without
 * the LED), sent for approval and approved: the document is generated by the synchronous queue.
 *
 * @param  array<int, int>  $clubs
 */
function cdlApprovedGroup(object $test, array $clubs): Proposal
{
    $client = Client::factory()->ownedBy($test->agent)->create(['company_name' => 'Caffè Rossi S.p.A.']);
    $test->actingAs($test->agent)->post(route('proposals.store'), ['client_id' => $client->id]);
    $proposal = Proposal::query()->where('client_id', $client->id)->latest('id')->firstOrFail();
    $version = $proposal->workingVersion;
    $rows = [];

    foreach ($clubs as $clubId => $seconds) {
        $rows[] = [
            'club_id' => $clubId,
            'partnership_tier_id' => $test->tier->id,
            'led_format_id' => $seconds > 0 ? $test->format->id : null,
            'led_seconds' => $seconds,
            'seats' => [],
        ];
    }

    $test->actingAs($test->agent)
        ->from(route('proposals.edit', ['proposal' => $proposal, 'passo' => 4]))
        ->put(route('proposals.update', $proposal), [
            'lock_version' => $proposal->lock_version,
            'client_id' => $proposal->client_id,
            'season_id' => $proposal->season_id,
            'starts_on' => $version?->starts_on?->toDateString(),
            'ends_on' => $version?->ends_on?->toDateString(),
            'clubs' => $rows,
        ])
        ->assertSessionHasNoErrors();

    $test->actingAs($test->agent)->post(route('proposals.groups.submit', $proposal->proposal_group_id))->assertSessionHasNoErrors();
    $test->actingAs($test->admin)->post(route('proposals.groups.approve', $proposal->proposal_group_id))->assertSessionHasNoErrors();

    return $proposal->refresh();
}

/**
 * @return list<LayoutPage>
 */
function cdlPages(DocumentLayout $layout): array
{
    $renderer = app(RendersPdf::class);
    assert($renderer instanceof FakePdfRenderer);

    return array_values(array_filter(
        $renderer->rendered[0]['pages'] ?? [],
        fn ($page): bool => $page instanceof LayoutPage && $page->layout === $layout,
    ));
}

/**
 * Infront clubs of a competition tier as facts of a composition.
 *
 * @return list<ClubFacts>
 */
function cdlFacts(int $count, int $tier): array
{
    return array_map(
        fn (Club $club): ClubFacts => new ClubFacts($club->id, 'TOP', true, null, false, $tier),
        Club::factory()->infront()->count($count)->create()->all(),
    );
}

it('M09 F-03, D-251: the KPI of the campaign come from the frozen version, only the clubs of the competition of the slide', function () {
    Slide::factory()->forSeason($this->season)->section('BRAND_EXPOSURE', 80)->layout(DocumentLayout::CampaignKpis)->document(SlideDocumentType::Network)->create(['title' => 'KPI campagna']);
    Slide::factory()->forSeason($this->season)->section('BRAND_EXPOSURE', 81)->layout(DocumentLayout::CampaignKpis)->document(SlideDocumentType::Network)
        ->withCondition(SlideConditionType::CompetitionTier, '2')
        ->create(['title' => 'KPI campagna Serie B', 'layout_options' => ['text_color' => '#003876']]);

    // Lazio 1′ and Empoli 1′30″ of LED, Roma without LED.
    $proposal = cdlApprovedGroup($this, [$this->lazio->id => 60, $this->roma->id => 0, $this->empoli->id => 90]);
    $version = $proposal->currentVersion;
    $document = Document::query()->where('proposal_group_id', $proposal->proposal_group_id)->whereNull('superseded_at')->sole();
    [$all, $serieB] = cdlPages(DocumentLayout::CampaignKpis);
    $months = (int) $version->campaign_months;

    expect($document->status)->toBe(DocumentStatus::Ready)
        // The whole proposal: the totals frozen on the version, 19 + 19 + 21 matches, 4 × 19 + 6 × 21 spots.
        ->and($version->total_matches)->toBe(59)
        ->and($version->total_spots)->toBe(202)
        ->and($all->data['lines'])->toMatchArray([
            'months' => $months === 1 ? '1 Mese' : $months.' Mesi',
            'period' => CampaignKpisLayout::month($version->campaign_starts_on).' - '.CampaignKpisLayout::month($version->campaign_starts_on->copy()->addMonthsNoOverflow($months - 1)),
            'teams' => '3 Squadre',
            'matches' => '59 Partite',
            'league' => 'Campionato',
            'spots' => '202 SPOT',
            'spots_season' => 'Passaggi LED totali Stagione '.$this->season->code,
            'spot_format' => '(format 15 secondi cad.)',
        ])
        // No competition with the top match KPI (D-036): the sentence without the top matches.
        ->and($all->data['sentence'])->toBe('59 partite casalinghe di campionato')
        ->and($all->data['title'])->toBeNull()
        ->and($all->data['textColor'])->toBe(CampaignKpisLayout::TEXT_COLOR)
        // Serie B only: Empoli, 21 matches, 6 × 21 spots (D-251).
        ->and($serieB->data['lines'])->toMatchArray(['teams' => '1 Squadra', 'matches' => '21 Partite', 'spots' => '126 SPOT'])
        ->and($serieB->data['sentence'])->toBe('21 partite casalinghe di campionato')
        ->and($serieB->data['textColor'])->toBe('#003876');
});

it('D-036: the sentence counts the top matches of the version only when the clubs play a competition with the KPI', function () {
    $this->serieA->competition->update(['has_top_match_kpi' => true]);
    Slide::factory()->forSeason($this->season)->section('BRAND_EXPOSURE', 80)->layout(DocumentLayout::CampaignKpis)->document(SlideDocumentType::Network)
        ->withCondition(SlideConditionType::CompetitionTier, '1')->create(['title' => 'KPI campagna Serie A']);
    Slide::factory()->forSeason($this->season)->section('BRAND_EXPOSURE', 81)->layout(DocumentLayout::CampaignKpis)->document(SlideDocumentType::Network)
        ->withCondition(SlideConditionType::CompetitionTier, '2')->create(['title' => 'KPI campagna Serie B']);

    $proposal = cdlApprovedGroup($this, [$this->lazio->id => 60, $this->empoli->id => 60]);
    $top = $proposal->currentVersion->top_matches;
    [$serieA, $serieB] = cdlPages(DocumentLayout::CampaignKpis);

    expect($serieA->data['sentence'])->toBe($top === null
        ? '19 partite casalinghe di campionato'
        : '19 partite casalinghe di campionato, di cui '.$top.' top match*')
        ->and($serieB->data['sentence'])->toBe('21 partite casalinghe di campionato');
});

it('D-396: the KPI of the campaign have one page per variant, with its title', function () {
    Slide::factory()->forSeason($this->season)->section('BRAND_EXPOSURE', 80)->layout(DocumentLayout::CampaignKpis)->document(SlideDocumentType::Network)->create(['title' => 'KPI campagna']);
    $facts = cdlFacts(2, 1);

    $composition = app(DocumentComposer::class)->compose(new CompositionInput($this->season, [new VariantFacts('A', $facts), new VariantFacts('B', $facts)]));
    $campaign = array_values(array_filter($composition->slides, fn ($slide): bool => $slide->slide->layout_code === DocumentLayout::CampaignKpis))[0];

    expect(array_map(fn ($instance): ?string => $instance->variantLetter, $campaign->instances))->toBe(['A', 'B'])
        ->and($campaign->pageCount())->toBe(2);
});

it('M09 §13: the digital key figures go on every 12 clubs and the composition counts the pages', function () {
    Slide::factory()->forSeason($this->season)->section('CLUB', 40)->layout(DocumentLayout::DigitalFigures)->document(SlideDocumentType::Network)->create(['title' => 'Digital']);
    Slide::factory()->forSeason($this->season)->section('CLUB', 41)->layout(DocumentLayout::DigitalFigures)->document(SlideDocumentType::Network)
        ->withCondition(SlideConditionType::CompetitionTier, '2')->create(['title' => 'Digital Serie B']);
    $compose = fn (int $serieA, int $serieB): array => array_map(
        fn ($slide): int => $slide->pageCount(),
        array_values(array_filter(
            app(DocumentComposer::class)->compose(new CompositionInput($this->season, [new VariantFacts('A', [...cdlFacts($serieA, 1), ...cdlFacts($serieB, 2)])]))->slides,
            fn ($slide): bool => $slide->slide->layout_code === DocumentLayout::DigitalFigures,
        )),
    );

    expect($compose(10, 2))->toBe([1, 1])
        ->and($compose(11, 2))->toBe([2, 1])
        ->and($compose(20, 5))->toBe([3, 1]);

    $clubs = array_map(fn (array $club): array => $club + ['values' => [1, 2, 3, 4, 5]], SampleDeck::clubList(13, null));
    $pages = DigitalFiguresLayout::pages('/sfondo.png', $clubs, [10, null, 30, 40, 50], 'n.d.');

    expect($pages)->toHaveCount(2)
        ->and($pages[0]->data['rows'])->toHaveCount(12)
        ->and($pages[0]->data['totals'])->toBeNull()
        ->and($pages[1]->data['rows'])->toHaveCount(1)
        ->and($pages[1]->data['totals'])->toBe(['10', 'n.d.', '30', '40', '50'])
        ->and(DigitalFiguresLayout::pageCount(0))->toBe(1)
        ->and(DigitalFiguresLayout::pageCount(24))->toBe(2);
});

it('M09 F-03, D-520: the digital key figures write the followers in force of the clubs and "n.d." where they miss', function () {
    Slide::factory()->forSeason($this->season)->section('CLUB', 40)->layout(DocumentLayout::DigitalFigures)->document(SlideDocumentType::Network)->create(['title' => 'Digital']);
    cdlKpis($this->season, $this->lazio, ['FACEBOOK_FOLLOWERS' => 2_100_000, 'INSTAGRAM_FOLLOWERS' => 1_450_000, 'TIKTOK_FOLLOWERS' => 745_400]);
    cdlKpis($this->season, $this->roma, ['FACEBOOK_FOLLOWERS' => 1_900_000, 'X_FOLLOWERS' => 638]);

    $proposal = cdlApprovedGroup($this, [$this->lazio->id => 60, $this->roma->id => 60]);
    $document = Document::query()->where('proposal_group_id', $proposal->proposal_group_id)->whereNull('superseded_at')->sole();
    [$page] = cdlPages(DocumentLayout::DigitalFigures);

    expect($page->data['rows'])->toBe([
        ['name' => 'SS Lazio', 'logo' => $page->data['rows'][0]['logo'], 'values' => ['2,1 mln', '1,5 mln', 'n.d.', 'n.d.', '745 k']],
        ['name' => 'AS Roma', 'logo' => $page->data['rows'][1]['logo'], 'values' => ['1,9 mln', 'n.d.', '638', 'n.d.', 'n.d.']],
    ])
        ->and($page->data['rows'][0]['logo'])->toBeString()
        ->and($page->data['totals'])->toBe(['4,0 mln', '1,5 mln', '638', 'n.d.', '745 k'])
        // Cover, digital key figures, recap, closing.
        ->and($document->page_count)->toBe(4);
});

it('layout §4.4: the texts sit on the bands, the sentence wraps in its box and shrinks before it is cut', function () {
    $fitter = app(TextFitter::class);
    $page = CampaignKpisLayout::page('/sfondo.png', 1, Carbon::parse('2027-08-01'), Carbon::parse('2027-08-01'), 2, 38, 152, '2027-28', '38 partite casalinghe di campionato, di cui 10 top match*', 'n.d.', 'Proposta B');
    $view = CampaignKpisLayout::viewData($page->data, $fitter, fn (string $path): string => $path);
    $byText = array_column($view['texts'], null, 'text');

    expect($page->data['lines']['months'])->toBe('1 Mese')
        ->and($page->data['lines']['period'])->toBe('Agosto 2027 - Agosto 2027')
        ->and($byText['1 Mese'])->toMatchArray(['top' => 332, 'left' => 1038 - CampaignKpisLayout::LINE_WIDTH / 2, 'color' => '#FFFFFF', 'align' => 'center'])
        ->and($byText['2 Squadre']['top'])->toBe(528)
        ->and($byText['152 SPOT']['top'])->toBe(830)
        ->and($byText['Proposta B'])->toMatchArray(['top' => CampaignKpisLayout::TITLE_TOP, 'color' => '#000000']);

    // The sentence: at most 3 lines in the box SENTENCE_BOX, black.
    [$boxLeft, $boxTop] = CampaignKpisLayout::SENTENCE_BOX;
    $sentence = array_values(array_filter($view['texts'], fn (array $text): bool => $text['left'] === $boxLeft && $text['top'] >= $boxTop));
    expect(count($sentence))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(3)
        ->and($sentence[0]['color'])->toBe('#000000')
        ->and(implode(' ', array_column($sentence, 'text')))->toBe('38 partite casalinghe di campionato, di cui 10 top match*');

    [$lines, $size] = CampaignKpisLayout::wrap(str_repeat('parola lunghissima ', 40), $fitter, 33.3, 600, 3);
    expect($lines)->toHaveCount(3)
        ->and($size)->toBe(23.3)
        ->and($lines[2])->toEndWith('…');

    $empty = CampaignKpisLayout::page('/sfondo.png', null, null, null, 0, 0, 0, '2027-28', '0 partite casalinghe di campionato', 'n.d.');
    expect($empty->data['lines']['months'])->toBe('n.d.')
        ->and($empty->data['lines']['period'])->toBe('n.d.');
});

it('D-512, F7-03: the preview of the KPI of the campaign and of the digital key figures uses sample data', function () {
    $campaign = Slide::factory()->forSeason($this->season)->section('BRAND_EXPOSURE', 80)->layout(DocumentLayout::CampaignKpis)->document(SlideDocumentType::Network)->create();
    $digital = Slide::factory()->forSeason($this->season)->section('CLUB', 40)->layout(DocumentLayout::DigitalFigures)->document(SlideDocumentType::Network)->create();

    $this->actingAs($this->admin)->get(route('content.slides.preview', ['slide' => $campaign, 'layout_options' => ['text_color' => '#111111']]))->assertOk();
    $this->actingAs($this->admin)->get(route('content.slides.preview', $digital))->assertOk();

    $renderer = app(RendersPdf::class);
    assert($renderer instanceof FakePdfRenderer);
    [$first, $second] = $renderer->screenshots;
    assert($first instanceof LayoutPage && $second instanceof LayoutPage);

    expect($first->layout)->toBe(DocumentLayout::CampaignKpis)
        ->and($first->data['lines']['months'])->toBe('10 Mesi')
        ->and($first->data['lines']['period'])->toBe('Agosto 2027 - Maggio 2028')
        ->and($first->data['sentence'])->toBe('38 partite casalinghe di campionato, di cui 10 top match*')
        ->and($first->data['textColor'])->toBe('#111111')
        ->and($second->layout)->toBe(DocumentLayout::DigitalFigures)
        ->and($second->data['rows'])->toHaveCount(6)
        ->and($second->data['totals'])->toHaveCount(5);
});
