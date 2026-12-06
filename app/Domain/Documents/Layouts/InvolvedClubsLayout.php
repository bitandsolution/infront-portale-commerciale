<?php

namespace App\Domain\Documents\Layouts;

use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentFontWeight;
use App\Enums\DocumentLayout;
use Closure;

/**
 * Clubs involved in a network proposal (layout-dinamici §4.2, M09 F-03; F7-02): logo and short name
 * of every club on a grid chosen by their number, inside the free area of the background. With a
 * condition on the competition only the clubs of that competition (D-251). The page shows at most
 * 16 clubs: beyond them the composition warns (DocumentLayout::clubCapacity()). The used rows are
 * centred in the area and a last row with fewer clubs is centred too. The text colour is an option
 * of the slide (D-250).
 */
final class InvolvedClubsLayout
{
    /** Free area of the background [left, top, width, height]. */
    public const AREA = [113, 250, 1694, 700];

    public const TEXT_COLOR = '#333333';

    /** Space between the logo and the name. */
    public const NAME_GAP = 16;

    /** Horizontal padding of the name inside its cell. */
    public const NAME_PADDING = 12;

    /**
     * Grids by number of clubs (up to): columns, logo side, size of the name (Interstate Bold).
     *
     * @var list<array{int, int, int, float}>
     */
    public const GRIDS = [
        [4, 2, 220, 32.0],
        [9, 3, 160, 26.7],
        [16, 4, 120, 21.3],
    ];

    /**
     * @param  list<array{name: string, logo: string|null}>  $clubs  in the order of the document
     */
    public static function page(string $backgroundPath, array $clubs, ?string $textColor = null): LayoutPage
    {
        return new LayoutPage(DocumentLayout::InvolvedClubs, $backgroundPath, [
            'clubs' => array_slice($clubs, 0, (int) DocumentLayout::InvolvedClubs->clubCapacity()),
            'textColor' => $textColor ?? self::TEXT_COLOR,
        ]);
    }

    /**
     * The grid of a number of clubs: columns, logo side and size of the name.
     *
     * @return array{int, int, float}
     */
    public static function grid(int $clubs): array
    {
        foreach (self::GRIDS as [$upTo, $columns, $logo, $size]) {
            if ($clubs <= $upTo) {
                return [$columns, $logo, $size];
            }
        }

        [, $columns, $logo, $size] = self::GRIDS[count(self::GRIDS) - 1];

        return [$columns, $logo, $size];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(string): string  $asset
     * @return array{boxes: list<array<string, mixed>>, texts: list<array<string, mixed>>, logos: list<array<string, mixed>>}
     */
    public static function viewData(array $data, TextFitter $fitter, Closure $asset): array
    {
        $clubs = self::clubs($data['clubs'] ?? null);
        $color = is_string($data['textColor'] ?? null) ? $data['textColor'] : self::TEXT_COLOR;
        $view = ['boxes' => [], 'texts' => [], 'logos' => []];

        if ($clubs === []) {
            return $view;
        }

        [$columns, $logo, $size] = self::grid(count($clubs));
        [$areaLeft, $areaTop, $areaWidth, $areaHeight] = self::AREA;
        // The grid is square (2×2, 3×3, 4×4): the cells keep the same size whatever the clubs.
        $cellWidth = $areaWidth / $columns;
        $cellHeight = $areaHeight / $columns;
        $rows = (int) ceil(count($clubs) / $columns);
        $top = $areaTop + ($areaHeight - $rows * $cellHeight) / 2;
        $nameHeight = (int) ceil($size * 1.3);
        $blockHeight = $logo + self::NAME_GAP + $nameHeight;

        foreach (array_chunk($clubs, max(1, $columns)) as $row => $rowClubs) {
            $left = $areaLeft + ($areaWidth - count($rowClubs) * $cellWidth) / 2;
            $cellTop = $top + $row * $cellHeight + ($cellHeight - $blockHeight) / 2;

            foreach ($rowClubs as $column => $club) {
                $cellLeft = $left + $column * $cellWidth;

                if ($club['logo'] !== null) {
                    $view['logos'][] = [
                        'src' => $asset($club['logo']),
                        'left' => round($cellLeft + ($cellWidth - $logo) / 2, 1),
                        'top' => round($cellTop, 1),
                        'size' => $logo,
                    ];
                }

                $width = $cellWidth - 2 * self::NAME_PADDING;
                $name = $fitter->fit(mb_strtoupper($club['name']), DocumentFontWeight::Bold, $size, $width);
                $view['texts'][] = [
                    'left' => round($cellLeft + self::NAME_PADDING, 1),
                    'top' => round($cellTop + $logo + self::NAME_GAP, 1),
                    'width' => round($width, 1),
                    'height' => $nameHeight,
                    'align' => 'center',
                    'weight' => DocumentFontWeight::Bold->value,
                    'size' => $name->size,
                    'color' => $color,
                    'text' => $name->text,
                    'strike' => false,
                ];
            }
        }

        return $view;
    }

    /**
     * @return list<array{name: string, logo: string|null}>
     */
    private static function clubs(mixed $clubs): array
    {
        $list = [];

        foreach (is_array($clubs) ? $clubs : [] as $club) {
            if (is_array($club) && is_string($club['name'] ?? null)) {
                $list[] = ['name' => $club['name'], 'logo' => is_string($club['logo'] ?? null) ? $club['logo'] : null];
            }
        }

        return $list;
    }
}
