<?php

namespace App\Support\Documents;

use App\Domain\Documents\Data\DocumentPage;
use App\Domain\Documents\Data\NetworkRecap;
use App\Domain\Documents\Data\RecapRow;
use App\Domain\Documents\Data\RecapTotals;
use App\Domain\Documents\Data\StaticSlidePage;
use App\Domain\Documents\Layouts\NetworkRecapLayout;
use App\Enums\LayoutTextKey;
use App\Support\Text;
use GdImage;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Fictitious material of the PDF proof (fetta S1, D-309): backgrounds, static slides and club logos
 * drawn with GD, recap data with invented clubs and prices. Nothing real enters the repository;
 * on the VM "documents:try --samples" can use real images from DOCUMENT_SAMPLES_PATH instead.
 *
 * Every drawing is deterministic (fixed seeds), so the visual regression tests compare the same
 * pictures in CI and on the VM.
 */
final class SampleDeck
{
    public const DISCOUNT_NONE = 'none';

    public const DISCOUNT_PERCENT = 'percent';

    public const DISCOUNT_AMOUNT = 'amount';

    /**
     * Invented clubs: name, initials and colour of the logo.
     *
     * @var list<array{string, string, array{int, int, int}}>
     */
    private const CLUBS = [
        ['Atletico Borgoverde', 'AB', [0, 122, 61]],
        ['Sporting Valdarno', 'SV', [200, 16, 46]],
        ['Unione Calcio Lagomaggiore', 'UL', [0, 61, 165]],
        ['Real Colle Alto', 'RC', [255, 184, 28]],
        ['Polisportiva Riva Blu', 'PR', [0, 140, 200]],
        ['Virtus Montefosco', 'VM', [90, 40, 130]],
        ['Calcio Pianalto', 'CP', [30, 30, 30]],
        ['Dinamo Portosole', 'DP', [230, 90, 20]],
        ['Audace Valtorre', 'AV', [120, 120, 120]],
        // Accented name: lets Antonio check à, è, ò with Interstate (D-311).
        ['Società Sportiva Città di Castellò', 'SC', [10, 90, 70]],
        ['Fortitudo Mareluce', 'FM', [180, 20, 90]],
        ['Robur Serravecchia', 'RS', [60, 100, 160]],
    ];

    private const LONG_NAME = 'Associazione Sportiva Dilettantistica Unione Calcio Borgoverde e Valle del Torrente Alto';

    /**
     * Sample KPI of a club in the order of ClubKpisLayout::KPI_CODES (F7-04): fanbase, average fans,
     * attendance, home audience, broadcasts, season tickets.
     */
    public const CLUB_KPI_VALUES = [1_250_000, 32_400, 615_600, 18_300_000, 412, 21_800];

    /** Sources and periods of the sample KPI of a club, as the note lists them (F7-04). */
    public const CLUB_KPI_SOURCES = 'Ricerca di mercato (2026) · Dati del club (stagione 2026-27)';

    /** Sample digital figures of a club by KPI code (F7-04). */
    public const DIGITAL_CLUB_VALUES = [
        'FACEBOOK_FOLLOWERS' => 1_900_000,
        'INSTAGRAM_FOLLOWERS' => 1_350_000,
        'X_FOLLOWERS' => 420_000,
        'YOUTUBE_FOLLOWERS' => 185_000,
        'TIKTOK_FOLLOWERS' => 760_000,
        'DIGITAL_USERS' => 240_000,
        'DEM_CONTACTS' => 96_000,
    ];

    /** Sums of fans, live audience and stadium spectators of the sample network KPI (F7-02). */
    public const NETWORK_KPI_SUMS = [12_400_000, 3_150_000, 1_240_000];

    /**
     * Fictitious followers of a club of clubList() on the five social networks (F7-03): deterministic,
     * one of them missing for every fourth club.
     *
     * @return list<int|null>
     */
    public static function digitalValues(int $index): array
    {
        $values = [];

        foreach ([2_100_000, 1_450_000, 380_000, 260_000, 940_000] as $column => $base) {
            $values[] = $index % 4 === 3 && $column === 2 ? null : intdiv($base * (12 - $index % 12), 12);
        }

        return $values;
    }

    /**
     * Fictitious clubs of the layouts with a list of clubs (F7-02): $clubs clubs (1-16, the names
     * repeat after 12 with a number), the logos written into $folder, the first name very long with
     * $longNames.
     *
     * @return list<array{name: string, logo: string|null}>
     */
    public static function clubList(int $clubs, ?string $folder, bool $longNames = false): array
    {
        $list = [];

        for ($index = 0; $index < max(1, $clubs); $index++) {
            [$name, $initials, $color] = self::CLUBS[$index % count(self::CLUBS)];
            $round = intdiv($index, count(self::CLUBS));
            $logo = null;

            if ($folder !== null) {
                $logo = $folder.'/logo-'.strtolower($initials).($round > 0 ? '-'.$round : '').'.png';
                file_put_contents($logo, self::logo($initials, $color));
            }

            $list[] = [
                'name' => $longNames && $index === 0 ? self::LONG_NAME : $name.($round > 0 ? ' '.($round + 1) : ''),
                'logo' => $logo,
            ];
        }

        return $list;
    }

    /**
     * Fictitious recap: $clubs clubs (1-12), every third one with hospitality, optional discount and
     * a very long club name to try the fitting of the texts.
     */
    public static function recap(int $clubs, string $discount = self::DISCOUNT_NONE, bool $longNames = false, ?string $logosFolder = null): NetworkRecap
    {
        // Amounts in cents (whole numbers) inside the sample, written as decimal strings (C5).
        $rows = [];
        $listCents = 0;
        $matchesTotal = 0;
        $secondsTotal = 0;
        $spotsTotal = 0;
        $formats = ['TOP PARTNER · 1ª fila', 'PREMIUM PARTNER · Jumbo', '1ª fila', 'Domination', null];

        foreach (array_slice(self::CLUBS, 0, max(1, min($clubs, count(self::CLUBS)))) as $index => [$name, $initials, $color]) {
            $format = $formats[$index % count($formats)];
            $seconds = $format === null ? null : [60, 90, 120, 150][$index % 4];
            $matches = $format === null ? null : 19;
            $spots = $seconds === null ? null : intdiv($seconds, 15);
            $priceCents = $format === null ? 4_500_000 : (38_000 + 2_500 * $index) * 100;

            $logo = null;

            if ($logosFolder !== null) {
                $logo = $logosFolder.'/logo-'.strtolower($initials).'.png';
                file_put_contents($logo, self::logo($initials, $color));
            }

            $rows[] = new RecapRow(
                label: $longNames && $index === 0 ? self::LONG_NAME : $name,
                logoPath: $logo,
                format: $format === null ? Text::get('documents.network_recap.none') : ($longNames && $index === 0 ? $format.' · Ledwall con animazioni dedicate' : $format),
                matches: $matches,
                secondsPerMatch: $seconds,
                spotsPerMatch: $spots,
                listPrice: self::decimal($priceCents),
            );
            $listCents += $priceCents;

            if ($matches !== null && $spots !== null) {
                $matchesTotal += $matches;
                $secondsTotal += $seconds * $matches;
                $spotsTotal += $spots * $matches;
            }

            if ($index % 3 === 1) {
                $seats = 2 + $index % 3;
                $hospitalityCents = 150_000 * $seats;
                $rows[] = new RecapRow(
                    label: 'Hospitality Premium · '.$seats.' posti',
                    logoPath: null,
                    format: '',
                    matches: null,
                    secondsPerMatch: null,
                    spotsPerMatch: null,
                    listPrice: self::decimal($hospitalityCents),
                    isHospitality: true,
                );
                $listCents += $hospitalityCents;
            }
        }

        // 15% rounded half up to the cent (sample data only: the real discount is slice F5).
        [$label, $finalCents] = match ($discount) {
            self::DISCOUNT_PERCENT => [
                Text::get('documents.network_recap.discount_percent', ['value' => '15']),
                $listCents - intdiv($listCents * 15 + 50, 100),
            ],
            self::DISCOUNT_AMOUNT => [
                Text::get('documents.network_recap.discount_amount', ['value' => DocumentNumbers::amount('10000.00')]),
                $listCents - 1_000_000,
            ],
            default => [null, $listCents],
        };

        return new NetworkRecap(
            $rows,
            new RecapTotals($matchesTotal, $secondsTotal, $spotsTotal, self::decimal($listCents), $label, self::decimal($finalCents)),
            $clubs > 6 ? LayoutTextKey::RelegationNote->defaultText() : null,
        );
    }

    /**
     * Fictitious club recap (D-415, DM-04): the partnership, LED and hospitality rows of one club,
     * with a 15% discount.
     */
    public static function clubRecap(): NetworkRecap
    {
        $rows = [
            new RecapRow('Top Partner', null, Text::get('documents.network_recap.none'), null, null, null, '155680.00'),
            new RecapRow('LED', null, '2ª fila', 19, 90, 6, '28500.00'),
            new RecapRow('Hospitality Premium · 2 posti', null, '', null, null, null, '9000.00', isHospitality: true),
        ];

        return new NetworkRecap($rows, new RecapTotals(
            19,
            90 * 19,
            6 * 19,
            '193180.00',
            Text::get('documents.network_recap.discount_percent', ['value' => '15']),
            '164203.00',
        ));
    }

    /**
     * Client logo of the cover: a wide coloured rectangle with an invented name, transparent around.
     */
    public static function clientLogo(): string
    {
        $image = self::image(600, 200);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagealphablending($image, true);
        imagefilledrectangle($image, 10, 30, 590, 170, self::color($image, [20, 60, 120]));
        self::text($image, 'Caffè Esempio', 60, 125, 52, [255, 255, 255]);

        return self::png($image);
    }

    /**
     * A deck of $pages pages for documents:try and the M09-CA4 test (about 40 slides): a cover, the
     * recap of 12 clubs (two pages, with the continuation) and static slides up to the total, each
     * with its own picture. The images are written into $folder; with $samples the real images of
     * that folder are used instead, repeated if they are fewer than the pages.
     *
     * @return list<DocumentPage>
     */
    public static function deck(string $folder, int $pages = 40, ?string $samples = null): array
    {
        File::ensureDirectoryExists($folder);

        $images = $samples !== null ? self::sampleImages($samples) : [];
        $background = null;

        foreach ($images as $key => $image) {
            if (str_starts_with(strtolower(basename($image)), 'recap')) {
                $background = $image;
                unset($images[$key]);
            }
        }

        $images = array_values($images);

        if ($background === null) {
            $background = $folder.'/recap-background.png';
            file_put_contents($background, self::background('Infront Network - Recap proposta commerciale'));
        }

        // One different picture for each static slide, so the weight of the PDF is realistic
        // (identical images would be stored only once in the file).
        if ($images === []) {
            for ($index = 1; $index <= $pages; $index++) {
                $images[] = $path = $folder.sprintf('/slide-%02d.png', $index);
                file_put_contents($path, self::staticSlide($index));
            }
        }

        $recapPages = NetworkRecapLayout::pages(self::recap(12, self::DISCOUNT_PERCENT, false, $folder), $background);
        $deck = [new StaticSlidePage($images[0])];
        $static = max(0, $pages - 1 - count($recapPages));

        for ($index = 1; $index <= $static; $index++) {
            $deck[] = new StaticSlidePage($images[$index % count($images)]);

            // The recap sits towards the end, as in the real documents.
            if ($index === $static - 2) {
                $deck = [...$deck, ...$recapPages];
            }
        }

        if (count($deck) < $pages) {
            $deck = [...$deck, ...$recapPages];
        }

        return array_slice($deck, 0, $pages);
    }

    /**
     * Background of a layout in the style of the network template: light page, red pill and title in
     * capitals at the top left, red corner at the bottom right (layout-dinamici §4.8, slide 42).
     */
    public static function background(string $title): string
    {
        $image = self::canvas(1920, 1080, [246, 246, 246]);
        $red = self::color($image, [237, 28, 36]);
        imagefilledrectangle($image, 89, 78, 162, 104, $red);
        imagefilledellipse($image, 89, 91, 26, 26, $red);
        imagefilledellipse($image, 162, 91, 26, 26, $red);
        self::text($image, mb_strtoupper($title), 76, 182, 50, [17, 17, 17]);
        imagefilledpolygon($image, [1845, 1079, 1919, 985, 1919, 1079], $red);
        self::text($image, 'Documento di prova con dati fittizi', 56, 1060, 16, [120, 120, 120]);

        return self::png($image);
    }

    /**
     * Background of the KPI of the campaign (F7-03, layout-dinamici §4.4): the light page with four red
     * slanted bands under the texts written by the system, and the box of the sentence.
     */
    public static function campaignBackground(string $title): string
    {
        $image = imagecreatefromstring(self::background($title));

        if ($image === false) {
            return self::background($title);
        }

        self::campaignBands($image, [237, 28, 36]);

        return self::png($image);
    }

    /**
     * The four slanted bands of the KPI of the campaign: [top, bottom, left and right x at the top, left
     * and right x at the bottom] of each band. The third and the fourth band end before the title of
     * the variant and the sentence of the matches ([1250, 670…870], layout-dinamici §4.4), and the
     * fourth widens at the bottom to hold the line of the season (up to 760 px around x = 914).
     *
     * @param  array{int, int, int}  $rgb
     */
    public static function campaignBands(GdImage $image, array $rgb): void
    {
        $red = self::color($image, $rgb);

        foreach ([
            [300, 440, 583, 1423, 653, 1493],
            [500, 600, 588, 1348, 638, 1398],
            [650, 790, 677, 1157, 747, 1227],
            [810, 990, 500, 1225, 560, 1345],
        ] as [$top, $bottom, $topLeft, $topRight, $bottomLeft, $bottomRight]) {
            imagefilledpolygon($image, [$topLeft, $top, $topRight, $top, $bottomRight, $bottom, $bottomLeft, $bottom], $red);
        }
    }

    /**
     * A photo-like static slide: gradient and many soft shapes, so that its JPEG weighs about as
     * much as a real slide (150-300 KB).
     */
    public static function staticSlide(int $number): string
    {
        mt_srand(1000 + $number);
        $image = self::image(1920, 1080);
        [$r, $g, $b] = [mt_rand(20, 120), mt_rand(20, 120), mt_rand(40, 160)];

        for ($y = 0; $y < 1080; $y += 4) {
            $shade = (int) ($y / 1080 * 90);
            imagefilledrectangle($image, 0, $y, 1919, $y + 3, self::color($image, [min(255, $r + $shade), min(255, $g + $shade), min(255, $b + $shade)]));
        }

        for ($index = 0; $index < 2500; $index++) {
            $size = mt_rand(6, 90);
            imagefilledellipse(
                $image,
                mt_rand(0, 1919),
                mt_rand(0, 1079),
                $size,
                $size,
                (int) imagecolorallocatealpha($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), mt_rand(60, 115)),
            );
        }

        imagefilledrectangle($image, 0, 860, 1919, 1079, (int) imagecolorallocatealpha($image, 0, 0, 0, 50));
        self::text($image, 'Slide statica di prova '.$number, 80, 980, 56, [255, 255, 255]);
        mt_srand();

        return self::png($image);
    }

    /**
     * Client logo with its own background (a red band with white text): the strip of the LED takes
     * its colour (D-425).
     */
    public static function opaqueLogo(): string
    {
        $image = self::canvas(480, 120, [200, 16, 46]);
        self::text($image, 'ESEMPIO', 40, 88, 60, [255, 255, 255]);

        return self::png($image);
    }

    /**
     * Photo of a field for the LED simulation (DM-06), 1768×726 like the photos of the old system:
     * stands, the two rows of the LED left blank (light grey, rows at y 180–218 and 224–262 with a
     * dark line between them) and the pitch with its stripes.
     */
    public static function fieldPhoto(): string
    {
        $image = self::canvas(1768, 726, [70, 74, 84]);

        for ($y = 10; $y < 170; $y += 22) {
            for ($x = intdiv($y, 22) % 2 * 11; $x < 1768; $x += 22) {
                imagefilledellipse($image, $x, $y, 14, 14, self::color($image, [90 + ($x % 70), 92, 104]));
            }
        }

        imagefilledrectangle($image, 0, 170, 1767, 179, self::color($image, [120, 124, 130]));
        imagefilledrectangle($image, 0, 180, 1767, 218, self::color($image, [228, 228, 228]));
        imagefilledrectangle($image, 0, 219, 1767, 223, self::color($image, [40, 44, 52]));
        imagefilledrectangle($image, 0, 224, 1767, 262, self::color($image, [222, 222, 222]));

        for ($x = 0, $stripe = 0; $x < 1768; $x += 160, $stripe++) {
            imagefilledrectangle($image, $x, 263, min(1767, $x + 159), 725, self::color($image, $stripe % 2 === 0 ? [46, 140, 52] : [56, 156, 62]));
        }

        imageline($image, 0, 300, 1767, 300, self::color($image, [235, 235, 235]));

        return self::png($image);
    }

    /**
     * Club logo: coloured disc with the initials, transparent around it.
     *
     * @param  array{int, int, int}  $rgb
     */
    public static function logo(string $initials, array $rgb): string
    {
        $image = self::image(200, 200);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagealphablending($image, true);
        imagefilledellipse($image, 100, 100, 196, 196, self::color($image, $rgb));
        self::text($image, $initials, 38, 125, 64, [255, 255, 255]);

        return self::png($image);
    }

    /**
     * Images of the samples folder: JPEG or PNG of 1920×1080, sorted by name.
     *
     * @return list<string>
     */
    public static function sampleImages(string $folder): array
    {
        $images = [];

        foreach (glob(rtrim($folder, '/').'/*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [] as $path) {
            $size = @getimagesize($path);

            if (is_array($size) && $size[0] === 1920 && $size[1] === 1080) {
                $images[] = $path;
            }
        }

        sort($images);

        return $images;
    }

    /**
     * Cents as a decimal string: 4500000 → "45000.00".
     */
    private static function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array{int, int, int}  $rgb
     */
    private static function canvas(int $width, int $height, array $rgb): GdImage
    {
        $image = self::image($width, $height);
        imagefill($image, 0, 0, self::color($image, $rgb));

        return $image;
    }

    private static function image(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));

        if ($image === false) {
            throw new RuntimeException('GD cannot create the sample image.');
        }

        return $image;
    }

    /**
     * @param  array{int, int, int}  $rgb
     */
    private static function color(GdImage $image, array $rgb): int
    {
        return (int) imagecolorallocate(
            $image,
            max(0, min(255, $rgb[0])),
            max(0, min(255, $rgb[1])),
            max(0, min(255, $rgb[2])),
        );
    }

    /**
     * Text drawn with DejaVu Bold when available (deterministic), otherwise with GD's built-in font.
     *
     * @param  array{int, int, int}  $rgb
     */
    private static function text(GdImage $image, string $text, int $x, int $y, int $size, array $rgb): void
    {
        $font = config('documents.substitute_font_files.700');

        if (is_string($font) && is_file($font) && function_exists('imagettftext')) {
            imagettftext($image, $size * 0.75, 0, $x, $y, self::color($image, $rgb), $font, $text);

            return;
        }

        imagestring($image, 5, $x, $y - 15, $text, self::color($image, $rgb));
    }

    private static function png(GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();

        if ($png === '') {
            throw new RuntimeException('GD could not encode the sample image.');
        }

        return $png;
    }
}
