<?php

use App\Domain\Content\Data\CustomSlide;
use App\Domain\Content\Services\CustomSlideContent;
use App\Domain\Documents\Data\DocumentPage;
use App\Domain\Documents\Data\StaticSlidePage;
use App\Domain\Documents\Layouts\CampaignKpisLayout;
use App\Domain\Documents\Layouts\ClubKpisLayout;
use App\Domain\Documents\Layouts\CoverLayout;
use App\Domain\Documents\Layouts\CustomBlocksLayout;
use App\Domain\Documents\Layouts\DigitalClubLayout;
use App\Domain\Documents\Layouts\DigitalFiguresLayout;
use App\Domain\Documents\Layouts\InvolvedClubsLayout;
use App\Domain\Documents\Layouts\LedMockupLayout;
use App\Domain\Documents\Layouts\NetworkKpisLayout;
use App\Domain\Documents\Layouts\NetworkRecapLayout;
use App\Domain\Documents\Layouts\RecapStyle;
use App\Domain\Documents\Services\LogoStripColor;
use App\Domain\Documents\Services\PdfPipeline;
use App\Enums\CustomSlideLayout;
use App\Enums\DocumentType;
use App\Support\Documents\SampleDeck;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;

/*
| Visual regression of the layouts (layout-dinamici §6.5, D-311): each case is rendered by the same
| pipeline as the PDF and compared with the reference image in tests/Pdf/references, both reduced
| to 960×540 (tolerant of anti-aliasing). The references of the layouts are kept at full size
| (1920×1080), so the thin borders of the grids are visible when Antonio approves them; the static
| slide is kept reduced, since a full-size photo-like PNG would weigh megabytes. Cases: 2 clubs, discount with hospitality, 12 clubs on two slides, long
| names, static slide; DM-04: network and club cover, club recap, title of a variant on a recap; DM-06:
| LED simulation (Jumbo, Domination, perspective); DM-07: slides composed with blocks (one column,
| image on the left, content cut); F7-02: clubs involved (2 and 12 clubs, long name) and network KPI
| (2 and 12 clubs, missing values, long names); F7-03: campaign KPI (sentence on top matches, title of a
| variant, months not available) and digital key figures (2 clubs, 13 clubs on two pages, missing values); F7-04: KPI of the club and digital
| club (all values, missing values with the colour options). DejaVu substitute font, so CI and the VM draw the same pictures.
|
| A missing reference is written by the CI job "pdf" (VISUAL_REFERENCES_WRITE_MISSING=true) and
| committed to the branch of the pull request: Antonio approves it by looking at the image in the
| pull request. Anywhere else a missing reference fails the test. On a difference, the actual image
| and a map of the different pixels are written to storage/framework/testing/visual.
*/

const VISUAL_WIDTH = 960;

const VISUAL_HEIGHT = 540;

// A pixel counts as different when a channel differs by more than this (anti-aliasing tolerance).
const VISUAL_CHANNEL_TOLERANCE = 48;

// The images match when at most this share of the pixels is different.
const VISUAL_MAX_DIFFERENT = 0.005;

/**
 * The page of a case, with its images written into $folder.
 */
function visualCasePage(string $case, string $folder): DocumentPage
{
    if ($case === 'static_slide') {
        file_put_contents($folder.'/statica.png', SampleDeck::staticSlide(1));

        return new StaticSlidePage($folder.'/statica.png');
    }

    // DM-04: covers, club recap (D-415) and the title of a variant above a recap (D-396).
    if (str_starts_with($case, 'cover_')) {
        file_put_contents($folder.'/copertina.png', SampleDeck::background('Infront Opportunity 2027-28'));
        file_put_contents($folder.'/logo-cliente.png', SampleDeck::clientLogo());

        return CoverLayout::page(
            $folder.'/copertina.png',
            $case === 'cover_club' ? DocumentType::Club : DocumentType::Network,
            '24/05/2027',
            $folder.'/logo-cliente.png',
        );
    }

    // DM-06: simulation of the logo on the LED (D-398, D-424, D-425): Jumbo on both rows with the
    // transparent logo (black strip), Domination with the opaque logo (red strip and the line), the
    // 1ª fila in perspective.
    if (str_starts_with($case, 'led_')) {
        file_put_contents($folder.'/campo.png', SampleDeck::fieldPhoto());
        $opaque = $case === 'led_domination';
        file_put_contents($folder.'/logo-led.png', $opaque ? SampleDeck::opaqueLogo() : SampleDeck::clientLogo());
        [$width, $height] = $opaque ? [480, 120] : [600, 200];
        $rows = [[[0, 180], [1768, 180], [1768, 218], [0, 218]], [[0, 224], [1768, 224], [1768, 262], [0, 262]]];

        return LedMockupLayout::page(
            $folder.'/campo.png',
            1768,
            726,
            $case === 'led_perspective' ? [[[120, 168], [1700, 186], [1730, 226], [90, 214]]] : $rows,
            $case === 'led_domination' ? LedMockupLayout::STYLE_DOMINATION : LedMockupLayout::STYLE_ROWS,
            $folder.'/logo-led.png',
            $width,
            $height,
            LogoStripColor::of($folder.'/logo-led.png'),
            85,
            30,
        );
    }

    // DM-07: slides composed with blocks (D-399, D-431): one column with title, text, bullets and
    // table; the image of the slide on the left with an image block and its text; too much text,
    // cut with "…".
    if (str_starts_with($case, 'custom_')) {
        file_put_contents($folder.'/sfondo-personalizzata.png', SampleDeck::background('Slide personalizzata'));
        file_put_contents($folder.'/campo.png', SampleDeck::fieldPhoto());
        file_put_contents($folder.'/logo.png', SampleDeck::clientLogo());
        $long = str_repeat('Un testo molto lungo che occupa la slide per intero e va oltre lo spazio disponibile. ', 11);
        [$layout, $imageFileId, $blocks] = match ($case) {
            'custom_blocks' => [CustomSlideLayout::OneColumn, null, [
                ['key' => 'a', 'type' => 'title', 'text' => 'La proposta per Atletico Borgoverde'],
                ['key' => 'b', 'type' => 'text', 'text' => "Un pacchetto **su misura** per il marchio del cliente.\n- Visibilità LED su **tutte** le partite in casa\n- Hospitality Premium per 4 ospiti"],
                ['key' => 'c', 'type' => 'table', 'rows' => [['Club', 'Format', 'Minuti a partita'], ['Atletico Borgoverde', '1ª fila', '2′'], ['Sporting Valleverde', 'Jumbo', '1′30″']]],
            ]],
            'custom_image_text' => [CustomSlideLayout::ImageText, 1, [
                ['key' => 'a', 'type' => 'title', 'text' => 'Il marchio allo stadio'],
                ['key' => 'b', 'type' => 'image_text', 'file_id' => 2, 'text' => "Il logo ripetuto sul LED di bordocampo.\n- **90 minuti** di visibilità"],
            ]],
            default => [CustomSlideLayout::TwoColumns, null, [
                ['key' => 'a', 'type' => 'text', 'text' => $long, 'column' => 'left'],
                ['key' => 'b', 'type' => 'text', 'text' => $long, 'column' => 'left'],
                ['key' => 'c', 'type' => 'text', 'text' => $long, 'column' => 'right'],
                ['key' => 'd', 'type' => 'text', 'text' => $long, 'column' => 'right'],
                ['key' => 'e', 'type' => 'text', 'text' => $long, 'column' => 'left'],
                ['key' => 'f', 'type' => 'text', 'text' => $long, 'column' => 'right'],
            ]],
        };

        return CustomBlocksLayout::page(
            $folder.'/sfondo-personalizzata.png',
            new CustomSlide(1, 'Prova', $layout, 'BRAND_EXPOSURE', $imageFileId, CustomSlideContent::normalize($blocks)),
            [1 => ['path' => $folder.'/campo.png', 'width' => 1768, 'height' => 726], 2 => ['path' => $folder.'/logo.png', 'width' => 600, 'height' => 200]],
        );
    }

    // F7-02: clubs involved (grid 2×2 with 2 clubs, 4×4 with 12, a long name) and network KPI (2 and
    // 12 clubs, sums without values, long names).
    if (str_starts_with($case, 'involved_') || str_starts_with($case, 'network_kpis_')) {
        [$clubs, $longNames] = match ($case) {
            'involved_two_clubs', 'network_kpis_two_clubs' => [2, false],
            'involved_twelve_clubs', 'network_kpis_twelve_clubs' => [12, false],
            'network_kpis_missing' => [3, false],
            default => [5, true],
        };
        $list = SampleDeck::clubList($clubs, $folder, $longNames);

        if (str_starts_with($case, 'involved_')) {
            file_put_contents($folder.'/sfondo-club.png', SampleDeck::background('I club della proposta'));

            return InvolvedClubsLayout::page($folder.'/sfondo-club.png', $list);
        }

        file_put_contents($folder.'/sfondo-kpi.png', SampleDeck::background('Infront Football Network Serie A'));

        return NetworkKpisLayout::page(
            $folder.'/sfondo-kpi.png',
            $list,
            $case === 'network_kpis_missing' ? [1_840_000, null, null] : SampleDeck::NETWORK_KPI_SUMS,
            'n.d.',
        );
    }

    // F7-03: campaign KPI (D-036 sentence, title of a variant, months not available) and digital key
    // figures (2 clubs, 13 clubs on two pages with the totals on the last one, missing values).
    if (str_starts_with($case, 'campaign_kpis_')) {
        file_put_contents($folder.'/sfondo-campagna.png', SampleDeck::campaignBackground('La campagna'));
        $known = $case !== 'campaign_kpis_missing';

        return CampaignKpisLayout::page(
            backgroundPath: $folder.'/sfondo-campagna.png',
            months: $known ? 10 : null,
            start: $known ? Carbon::parse('2027-08-01') : null,
            end: $known ? Carbon::parse('2028-05-01') : null,
            teams: $case === 'campaign_kpis_variant_title' ? 1 : 12,
            matches: $case === 'campaign_kpis_variant_title' ? 19 : 228,
            spots: $case === 'campaign_kpis_variant_title' ? 76 : 912,
            season: '2027-28',
            sentence: $case === 'campaign_kpis_top_matches'
                ? 'La campagna prevede 228 partite in casa, di cui 40 top match contro le squadre di maggior richiamo.'
                : 'La campagna prevede 228 partite in casa di campionato.',
            missing: 'n.d.',
            title: $case === 'campaign_kpis_variant_title' ? 'Proposta B' : null,
        );
    }

    if (str_starts_with($case, 'digital_figures_')) {
        file_put_contents($folder.'/sfondo-digital.png', SampleDeck::background('Digital key figures'));
        [$count, $page] = match ($case) {
            'digital_figures_thirteen_page_1' => [13, 0],
            'digital_figures_thirteen_page_2' => [13, 1],
            default => [2, 0],
        };
        $rows = [];
        $totals = [null, null, null, null, null];

        foreach (SampleDeck::clubList($count, $folder) as $index => $club) {
            $values = $case === 'digital_figures_missing' && $index === 1
                ? [null, null, null, null, null]
                : SampleDeck::digitalValues($index);
            $rows[] = $club + ['values' => $values];

            foreach ($values as $column => $value) {
                if ($value !== null) {
                    $totals[$column] = ($totals[$column] ?? 0) + $value;
                }
            }
        }

        return DigitalFiguresLayout::pages($folder.'/sfondo-digital.png', $rows, $totals, 'n.d.')[$page];
    }

    // F7-04: KPI of the club and digital club on the standard grid (D-516), all the values or some
    // missing ("n.d.", D-520) with the colour options (D-250).
    if (str_starts_with($case, 'club_kpis_')) {
        file_put_contents($folder.'/sfondo-kpi-club.png', SampleDeck::background('I numeri del club'));
        $missing = $case === 'club_kpis_missing';

        return ClubKpisLayout::page(
            $folder.'/sfondo-kpi-club.png',
            $missing ? [1_250_000, null, 615_600, null, 412, null] : SampleDeck::CLUB_KPI_VALUES,
            'Fonti: '.SampleDeck::CLUB_KPI_SOURCES,
            'n.d.',
            $missing ? '#003876' : '#87D8F7',
            $missing ? '#111111' : null,
        );
    }

    if (str_starts_with($case, 'digital_club_')) {
        file_put_contents($folder.'/sfondo-digital-club.png', SampleDeck::background('Il club digitale'));
        $missing = $case === 'digital_club_missing';

        return DigitalClubLayout::page(
            $folder.'/sfondo-digital-club.png',
            $missing ? ['FACEBOOK_FOLLOWERS' => 1_900_000, 'TIKTOK_FOLLOWERS' => 760_000] : SampleDeck::DIGITAL_CLUB_VALUES,
            'n.d.',
            $missing ? '#C8102E' : null,
            $missing ? '#003876' : null,
        );
    }

    if ($case === 'club_recap') {
        file_put_contents($folder.'/sfondo-club.png', SampleDeck::background('Atletico Borgoverde - Proposta economica'));

        return NetworkRecapLayout::pages(
            SampleDeck::clubRecap(),
            $folder.'/sfondo-club.png',
            RecapStyle::club('#007A3D', 'Atletico Borgoverde'),
            'Proposta A',
        )[0];
    }

    file_put_contents($folder.'/sfondo.png', SampleDeck::background('Infront Network - Recap proposta commerciale'));

    if ($case === 'recap_variant_title') {
        return NetworkRecapLayout::pages(SampleDeck::recap(2, SampleDeck::DISCOUNT_PERCENT, false, $folder), $folder.'/sfondo.png', null, 'Proposta B')[0];
    }

    [$clubs, $discount, $longNames, $page] = match ($case) {
        'recap_two_clubs' => [2, SampleDeck::DISCOUNT_NONE, false, 0],
        'recap_discount_hospitality' => [3, SampleDeck::DISCOUNT_PERCENT, false, 0],
        'recap_twelve_clubs_page_1' => [12, SampleDeck::DISCOUNT_PERCENT, false, 0],
        'recap_twelve_clubs_page_2' => [12, SampleDeck::DISCOUNT_PERCENT, false, 1],
        'recap_long_names' => [3, SampleDeck::DISCOUNT_AMOUNT, true, 0],
        default => throw new InvalidArgumentException("Unknown visual case {$case}"),
    };

    return NetworkRecapLayout::pages(SampleDeck::recap($clubs, $discount, $longNames, $folder), $folder.'/sfondo.png')[$page];
}

/**
 * The PNG reduced to 960×540, the size of the comparison (an image already 960×540 is kept as is).
 */
function visualReduced(string $png): GdImage
{
    $image = imagecreatefrompng($png);

    if ($image !== false && imagesx($image) === VISUAL_WIDTH && imagesy($image) === VISUAL_HEIGHT) {
        return $image;
    }

    $reduced = $image === false ? false : imagescale($image, VISUAL_WIDTH, VISUAL_HEIGHT, IMG_BICUBIC);

    if ($reduced === false) {
        throw new RuntimeException("Cannot read the image {$png}.");
    }

    return $reduced;
}

/**
 * Share of different pixels between two images of the same size, and the map of the differences.
 *
 * @return array{float, GdImage}
 */
function visualDifference(GdImage $actual, GdImage $reference): array
{
    $map = imagecreatetruecolor(VISUAL_WIDTH, VISUAL_HEIGHT);
    $red = (int) imagecolorallocate($map, 255, 0, 0);
    $different = 0;

    for ($y = 0; $y < VISUAL_HEIGHT; $y++) {
        for ($x = 0; $x < VISUAL_WIDTH; $x++) {
            $a = imagecolorat($actual, $x, $y);
            $b = imagecolorat($reference, $x, $y);
            $delta = max(
                abs(($a >> 16 & 0xFF) - ($b >> 16 & 0xFF)),
                abs(($a >> 8 & 0xFF) - ($b >> 8 & 0xFF)),
                abs(($a & 0xFF) - ($b & 0xFF)),
            );

            if ($delta > VISUAL_CHANNEL_TOLERANCE) {
                $different++;
                imagesetpixel($map, $x, $y, $red);
            } else {
                $grey = (int) (((($b >> 16 & 0xFF) + ($b >> 8 & 0xFF) + ($b & 0xFF)) / 3) * 0.3 + 178);
                imagesetpixel($map, $x, $y, (int) imagecolorallocate($map, $grey, $grey, $grey));
            }
        }
    }

    return [$different / (VISUAL_WIDTH * VISUAL_HEIGHT), $map];
}

beforeEach(function () {
    $this->visualFolder = storage_path('framework/testing/visual');
    File::ensureDirectoryExists($this->visualFolder.'/sources');
});

it('layout §6.5 (D-311): the rendering matches the approved reference', function (string $case) {
    $folder = $this->visualFolder;
    $actualPng = "{$folder}/{$case}-full.png";
    $reference = base_path("tests/Pdf/references/{$case}.png");

    app(PdfPipeline::class)->screenshot(visualCasePage($case, $folder.'/sources'), $actualPng);
    $actual = visualReduced($actualPng);

    if (! is_file($reference)) {
        if (env('VISUAL_REFERENCES_WRITE_MISSING') === true || env('VISUAL_REFERENCES_WRITE_MISSING') === 'true') {
            File::ensureDirectoryExists(dirname($reference));

            if ($case === 'static_slide') {
                imagepng($actual, $reference, 9);
            } else {
                copy($actualPng, $reference);
            }

            fwrite(STDOUT, "\n      Riferimento creato: tests/Pdf/references/{$case}.png\n");
            expect(is_file($reference))->toBeTrue();

            return;
        }

        imagepng($actual, "{$folder}/{$case}-actual.png");
        $this->fail("Missing reference tests/Pdf/references/{$case}.png: the CI job \"pdf\" creates it on a pull request. Actual image: {$folder}/{$case}-actual.png");
    }

    [$share, $map] = visualDifference($actual, visualReduced($reference));

    if ($share > VISUAL_MAX_DIFFERENT) {
        imagepng($actual, "{$folder}/{$case}-actual.png");
        imagepng($map, "{$folder}/{$case}-diff.png");
    }

    expect($share)->toBeLessThanOrEqual(
        VISUAL_MAX_DIFFERENT,
        sprintf('%s: %.2f%% of the pixels differ from the reference (actual and diff in %s)', $case, $share * 100, $folder),
    );
})->with([
    'recap_two_clubs',
    'recap_discount_hospitality',
    'recap_twelve_clubs_page_1',
    'recap_twelve_clubs_page_2',
    'recap_long_names',
    'static_slide',
    'cover_network',
    'cover_club',
    'club_recap',
    'recap_variant_title',
    'led_rows',
    'led_domination',
    'led_perspective',
    'custom_blocks',
    'custom_image_text',
    'custom_cut',
    'involved_two_clubs',
    'involved_twelve_clubs',
    'involved_long_names',
    'network_kpis_two_clubs',
    'network_kpis_twelve_clubs',
    'network_kpis_missing',
    'network_kpis_long_names',
    'campaign_kpis_top_matches',
    'campaign_kpis_variant_title',
    'campaign_kpis_missing',
    'digital_figures_two_clubs',
    'digital_figures_thirteen_page_1',
    'digital_figures_thirteen_page_2',
    'digital_figures_missing',
    'club_kpis_full',
    'club_kpis_missing',
    'digital_club_full',
    'digital_club_missing',
]);
