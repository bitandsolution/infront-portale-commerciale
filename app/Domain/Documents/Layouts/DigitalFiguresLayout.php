<?php

namespace App\Domain\Documents\Layouts;

use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentFontWeight;
use App\Enums\DocumentLayout;
use App\Support\Documents\DocumentNumbers;
use Closure;

/**
 * Digital key figures (layout-dinamici §4.5, M09 F-03; F7-03): a table of the clubs with the followers
 * of the five social networks and, under it, the total of every network (ClubKpiSet, M08 RB-05). Icons
 * and labels of the totals are in the background. Up to 12 clubs per page: beyond them the table goes
 * on with the same background and the totals are only on the last page (M09 §13: the pages are
 * counted). A value the club does not have and a total without values are the "n.d." of the layout
 * texts (D-520). With a condition on the competition only the clubs of that competition (D-251). The
 * text colour of the slide (D-250) replaces the grey of all the texts.
 */
final class DigitalFiguresLayout
{
    /** KPI of the columns, in the order of the header. */
    public const KPI_CODES = ['FACEBOOK_FOLLOWERS', 'INSTAGRAM_FOLLOWERS', 'X_FOLLOWERS', 'YOUTUBE_FOLLOWERS', 'TIKTOK_FOLLOWERS'];

    /** Names of the networks in the header. */
    public const NETWORKS = ['Facebook', 'Instagram', 'X', 'YouTube', 'TikTok'];

    public const LEFT = 113;

    public const CLUB_WIDTH = 355;

    public const VALUE_WIDTH = 264;

    public const HEADER_TOP = 245;

    public const ROWS_TOP = 291;

    public const ROW_HEIGHT = 45;

    public const ROWS_PER_PAGE = 12;

    public const HEADER_SIZE = 24.0;

    public const TEXT_SIZE = 21.3;

    public const LOGO_LEFT = 124;

    public const LOGO_SIZE = 30;

    public const NAME_LEFT = 173;

    public const CELL_PADDING = 8;

    /** Centres of the totals, in the order of KPI_CODES. */
    public const TOTAL_CENTERS = [285, 659, 999, 1366, 1710];

    public const TOTAL_TOP = 872;

    public const TOTAL_SIZE = 46.7;

    public const TOTAL_WIDTH = 330;

    public const TEXT_COLOR = '#333333';

    public const BORDER_COLOR = '#000000';

    /**
     * @param  list<array{name: string, logo: string|null, values: list<int|null>}>  $clubs  values in the order of KPI_CODES
     * @param  list<int|null>  $totals  in the order of KPI_CODES, null without any value
     * @return list<LayoutPage>
     */
    public static function pages(string $backgroundPath, array $clubs, array $totals, string $missing, ?string $textColor = null): array
    {
        $format = fn (?int $value): string => $value === null ? $missing : DocumentNumbers::kpi($value);
        $rows = array_map(fn (array $club): array => [
            'name' => $club['name'],
            'logo' => $club['logo'],
            'values' => array_map($format, $club['values']),
        ], $clubs);
        $chunks = $rows === [] ? [[]] : array_chunk($rows, self::ROWS_PER_PAGE);
        $pages = [];

        foreach ($chunks as $index => $chunk) {
            $pages[] = new LayoutPage(DocumentLayout::DigitalFigures, $backgroundPath, [
                'rows' => $chunk,
                'totals' => $index === count($chunks) - 1 ? array_map($format, $totals) : null,
                'textColor' => $textColor ?? self::TEXT_COLOR,
            ]);
        }

        return $pages;
    }

    /** Number of pages of a table of $clubs clubs (M09 §13). */
    public static function pageCount(int $clubs): int
    {
        return max(1, (int) ceil($clubs / self::ROWS_PER_PAGE));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(string): string  $asset
     * @return array{boxes: list<array<string, mixed>>, texts: list<array<string, mixed>>, logos: list<array<string, mixed>>}
     */
    public static function viewData(array $data, TextFitter $fitter, Closure $asset): array
    {
        $color = is_string($data['textColor'] ?? null) ? $data['textColor'] : self::TEXT_COLOR;
        $rows = is_array($data['rows'] ?? null) ? array_values($data['rows']) : [];
        $view = ['boxes' => [], 'texts' => [], 'logos' => []];

        // Header: the names of the networks over the value columns, the club column without a title.
        $view['boxes'][] = self::cell(self::LEFT, self::HEADER_TOP, self::CLUB_WIDTH);

        foreach (self::NETWORKS as $index => $network) {
            $left = self::valueLeft($index);
            $view['boxes'][] = self::cell($left, self::HEADER_TOP, self::VALUE_WIDTH);
            $fitted = $fitter->fit($network, DocumentFontWeight::Black, self::HEADER_SIZE, self::VALUE_WIDTH - 2 * self::CELL_PADDING);
            $view['texts'][] = self::text($left + self::CELL_PADDING, self::HEADER_TOP, self::VALUE_WIDTH - 2 * self::CELL_PADDING, self::ROW_HEIGHT, 'center', DocumentFontWeight::Black, $fitted->size, $color, $fitted->text);
        }

        foreach ($rows as $index => $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null)) {
                continue;
            }

            $top = self::ROWS_TOP + $index * self::ROW_HEIGHT;
            $view['boxes'][] = self::cell(self::LEFT, $top, self::CLUB_WIDTH);

            if (is_string($row['logo'] ?? null)) {
                $view['logos'][] = [
                    'src' => $asset($row['logo']),
                    'left' => self::LOGO_LEFT,
                    'top' => $top + (self::ROW_HEIGHT - self::LOGO_SIZE) / 2,
                    'size' => self::LOGO_SIZE,
                ];
            }

            $nameWidth = self::LEFT + self::CLUB_WIDTH - self::CELL_PADDING - self::NAME_LEFT;
            $name = $fitter->fit(mb_strtoupper($row['name']), DocumentFontWeight::Bold, self::TEXT_SIZE, $nameWidth);
            $view['texts'][] = self::text(self::NAME_LEFT, $top, $nameWidth, self::ROW_HEIGHT, 'left', DocumentFontWeight::Bold, $name->size, $color, $name->text);
            $values = is_array($row['values'] ?? null) ? array_values($row['values']) : [];

            foreach (self::KPI_CODES as $column => $code) {
                $left = self::valueLeft($column);
                $view['boxes'][] = self::cell($left, $top, self::VALUE_WIDTH);
                $value = $values[$column] ?? null;

                if (is_string($value)) {
                    $fitted = $fitter->fit($value, DocumentFontWeight::Bold, self::TEXT_SIZE, self::VALUE_WIDTH - 2 * self::CELL_PADDING);
                    $view['texts'][] = self::text($left + self::CELL_PADDING, $top, self::VALUE_WIDTH - 2 * self::CELL_PADDING, self::ROW_HEIGHT, 'center', DocumentFontWeight::Bold, $fitted->size, $color, $fitted->text);
                }
            }
        }

        $totals = is_array($data['totals'] ?? null) ? array_values($data['totals']) : [];

        foreach (self::TOTAL_CENTERS as $index => $center) {
            $total = $totals[$index] ?? null;

            if (! is_string($total)) {
                continue;
            }

            $fitted = $fitter->fit($total, DocumentFontWeight::Black, self::TOTAL_SIZE, self::TOTAL_WIDTH);
            $view['texts'][] = self::text($center - self::TOTAL_WIDTH / 2, self::TOTAL_TOP, self::TOTAL_WIDTH, (int) ceil(self::TOTAL_SIZE), 'center', DocumentFontWeight::Black, $fitted->size, $color, $fitted->text);
        }

        return $view;
    }

    private static function valueLeft(int $column): int
    {
        return self::LEFT + self::CLUB_WIDTH + $column * self::VALUE_WIDTH;
    }

    /**
     * @return array<string, mixed>
     */
    private static function cell(int $left, int $top, int $width): array
    {
        return ['left' => $left, 'top' => $top, 'width' => $width, 'height' => self::ROW_HEIGHT, 'border' => self::BORDER_COLOR, 'background' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private static function text(float|int $left, float|int $top, float|int $width, int $height, string $align, DocumentFontWeight $weight, float $size, string $color, string $text): array
    {
        return [
            'left' => $left,
            'top' => $top,
            'width' => $width,
            'height' => $height,
            'align' => $align,
            'weight' => $weight->value,
            'size' => $size,
            'color' => $color,
            'text' => $text,
            'strike' => false,
        ];
    }
}
