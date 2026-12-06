<?php

namespace App\Domain\Documents\Layouts;

use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentFontWeight;
use App\Enums\DocumentLayout;
use App\Support\Documents\DocumentNumbers;
use Closure;

/**
 * Digital figures of a club (layout-dinamici §4.7, M09 F-03; F7-04): the followers of the five social
 * networks, the digital users and the DEM contacts on the standard grid, and the total of the digital
 * fanbase: the sum of the five social networks and of the digital users, only of the values present,
 * DEM contacts excluded (D-517). Icons and labels are in the background (D-516). A missing value, or
 * a total without any value, is the "n.d." of the layout texts (D-520). The text colour of the slide
 * colours the values, the accent colour the total.
 */
final class DigitalClubLayout
{
    /** Followers of the social networks, from the left. */
    public const SOCIAL_CODES = ['FACEBOOK_FOLLOWERS', 'INSTAGRAM_FOLLOWERS', 'X_FOLLOWERS', 'YOUTUBE_FOLLOWERS', 'TIKTOK_FOLLOWERS'];

    public const USERS_CODE = 'DIGITAL_USERS';

    public const DEM_CODE = 'DEM_CONTACTS';

    /** KPI summed in the total of the digital fanbase (D-517). */
    public const TOTAL_CODES = [...self::SOCIAL_CODES, self::USERS_CODE];

    public const SOCIAL_LEFT = 960;

    public const SOCIAL_STEP = 160;

    public const SOCIAL_TOP = 625;

    public const SOCIAL_WIDTH = 200;

    public const SOCIAL_HEIGHT = 90;

    /** Boxes [left, top, width, height] of the digital users and of the DEM contacts. */
    public const USERS_BOX = [208, 520, 680, 60];

    public const DEM_BOX = [208, 637, 680, 60];

    public const VALUE_SIZE = 28.0;

    public const TOTAL_BOX = [170, 837, 1595, 80];

    public const TOTAL_SIZE = 56.0;

    public const TEXT_COLOR = '#333333';

    /**
     * @param  array<string, int|null>  $values  KPI code → value, null or absent when missing
     * @param  string  $missing  the "n.d." of the layout texts (D-520)
     */
    public static function page(string $backgroundPath, array $values, string $missing, ?string $accentColor = null, ?string $textColor = null): LayoutPage
    {
        $format = fn (?int $value): string => $value === null ? $missing : DocumentNumbers::kpi($value);

        return new LayoutPage(DocumentLayout::DigitalClub, $backgroundPath, [
            'social' => array_map(fn (string $code): string => $format($values[$code] ?? null), self::SOCIAL_CODES),
            'users' => $format($values[self::USERS_CODE] ?? null),
            'dem' => $format($values[self::DEM_CODE] ?? null),
            'total' => $format(self::total($values)),
            'accentColor' => $accentColor ?? self::TEXT_COLOR,
            'textColor' => $textColor ?? self::TEXT_COLOR,
        ]);
    }

    /**
     * Total of the digital fanbase (D-517): the five social networks and the digital users, only the
     * values present; null when none is.
     *
     * @param  array<string, int|null>  $values
     */
    public static function total(array $values): ?int
    {
        $present = array_values(array_filter(
            array_map(fn (string $code): ?int => $values[$code] ?? null, self::TOTAL_CODES),
            fn (?int $value): bool => $value !== null,
        ));

        return $present === [] ? null : array_sum($present);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(string): string  $asset
     * @return array{boxes: list<array<string, mixed>>, texts: list<array<string, mixed>>, logos: list<array<string, mixed>>}
     */
    public static function viewData(array $data, TextFitter $fitter, Closure $asset): array
    {
        $color = is_string($data['textColor'] ?? null) ? $data['textColor'] : self::TEXT_COLOR;
        $accent = is_string($data['accentColor'] ?? null) ? $data['accentColor'] : self::TEXT_COLOR;
        $view = ['boxes' => [], 'texts' => [], 'logos' => []];
        $social = is_array($data['social'] ?? null) ? array_values($data['social']) : [];

        foreach (self::SOCIAL_CODES as $index => $code) {
            $value = $social[$index] ?? null;

            if (is_string($value)) {
                $view['texts'][] = self::text(
                    [self::SOCIAL_LEFT + $index * self::SOCIAL_STEP, self::SOCIAL_TOP, self::SOCIAL_WIDTH, self::SOCIAL_HEIGHT],
                    $value, $fitter, DocumentFontWeight::Bold, self::VALUE_SIZE, $color,
                );
            }
        }

        foreach (['users' => self::USERS_BOX, 'dem' => self::DEM_BOX] as $key => $box) {
            $value = $data[$key] ?? null;

            if (is_string($value)) {
                $view['texts'][] = self::text($box, $value, $fitter, DocumentFontWeight::Bold, self::VALUE_SIZE, $color);
            }
        }

        $total = $data['total'] ?? null;

        if (is_string($total)) {
            $view['texts'][] = self::text(self::TOTAL_BOX, $total, $fitter, DocumentFontWeight::Black, self::TOTAL_SIZE, $accent);
        }

        return $view;
    }

    /**
     * A value centred in its box, vertically too.
     *
     * @param  array{int, int, int, int}  $box
     * @return array<string, mixed>
     */
    private static function text(array $box, string $value, TextFitter $fitter, DocumentFontWeight $weight, float $size, string $color): array
    {
        [$left, $top, $width, $height] = $box;
        $fitted = $fitter->fit($value, $weight, $size, $width);

        return [
            'left' => $left,
            'top' => $top + (int) round(($height - $size) / 2),
            'width' => $width,
            'height' => (int) ceil($size),
            'align' => 'center',
            'weight' => $weight->value,
            'size' => $fitted->size,
            'color' => $color,
            'text' => $fitted->text,
            'strike' => false,
        ];
    }
}
