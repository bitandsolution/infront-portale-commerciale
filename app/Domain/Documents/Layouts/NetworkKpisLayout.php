<?php

namespace App\Domain\Documents\Layouts;

use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentFontWeight;
use App\Enums\DocumentLayout;
use App\Support\Documents\DocumentNumbers;
use Closure;

/**
 * Network KPI (layout-dinamici §4.3, M09 F-03; F7-02): the clubs on the left, two columns of up to six
 * rows (12 clubs, beyond them the composition warns), and on the right the sums of fans, live
 * audience and stadium spectators of those clubs (ClubKpiSet, M08 RB-05). Labels and sources are in
 * the background. With a condition on the competition, clubs and sums are only those of that
 * competition (D-251). A sum without any club with the value shows the "n.d." of the layout texts
 * (D-520). The text colour is an option of the slide (D-250): it replaces both default colours.
 */
final class NetworkKpisLayout
{
    /** KPI summed on the page, from the top: fans, live audience, stadium spectators (D-108). */
    public const KPI_CODES = ['FANBASE_ITALY', 'HOME_AUDIENCE', 'ANNUAL_ATTENDANCE'];

    /** Top of each value, in the order of KPI_CODES. */
    public const VALUE_TOPS = [302, 536, 744];

    public const VALUE_CENTER = 1345;

    public const VALUE_WIDTH = 760;

    public const VALUE_SIZE = 93.3;

    public const VALUE_COLOR = '#000000';

    public const LOGO_LEFT = 113;

    public const LOGO_TOP = 264;

    public const LOGO_SIZE = 94;

    public const NAME_LEFT = 230;

    public const NAME_WIDTH = 370;

    public const NAME_SIZE = 26.7;

    public const NAME_COLOR = '#333333';

    public const COLUMN_STEP = 510;

    public const ROW_STEP = 110;

    public const COLUMNS = 2;

    /**
     * @param  list<array{name: string, logo: string|null}>  $clubs  in the order of the document
     * @param  list<int|null>  $values  sums in the order of KPI_CODES, null when no club has the value
     */
    public static function page(string $backgroundPath, array $clubs, array $values, string $missing, ?string $textColor = null): LayoutPage
    {
        return new LayoutPage(DocumentLayout::NetworkKpis, $backgroundPath, [
            'clubs' => array_slice($clubs, 0, (int) DocumentLayout::NetworkKpis->clubCapacity()),
            'values' => array_map(fn (?int $value): string => $value === null ? $missing : DocumentNumbers::kpi($value), $values),
            'textColor' => $textColor,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(string): string  $asset
     * @return array{boxes: list<array<string, mixed>>, texts: list<array<string, mixed>>, logos: list<array<string, mixed>>}
     */
    public static function viewData(array $data, TextFitter $fitter, Closure $asset): array
    {
        $textColor = is_string($data['textColor'] ?? null) ? $data['textColor'] : null;
        $view = ['boxes' => [], 'texts' => [], 'logos' => []];

        foreach (is_array($data['clubs'] ?? null) ? array_values($data['clubs']) : [] as $index => $club) {
            if (! is_array($club) || ! is_string($club['name'] ?? null)) {
                continue;
            }

            $column = $index % self::COLUMNS;
            $top = self::LOGO_TOP + intdiv($index, self::COLUMNS) * self::ROW_STEP;
            $shift = $column * self::COLUMN_STEP;

            if (is_string($club['logo'] ?? null)) {
                $view['logos'][] = [
                    'src' => $asset($club['logo']),
                    'left' => self::LOGO_LEFT + $shift,
                    'top' => $top,
                    'size' => self::LOGO_SIZE,
                ];
            }

            $name = $fitter->fit(mb_strtoupper($club['name']), DocumentFontWeight::Bold, self::NAME_SIZE, self::NAME_WIDTH);
            $view['texts'][] = [
                'left' => self::NAME_LEFT + $shift,
                'top' => $top,
                'width' => self::NAME_WIDTH,
                'height' => self::LOGO_SIZE,
                'align' => 'left',
                'weight' => DocumentFontWeight::Bold->value,
                'size' => $name->size,
                'color' => $textColor ?? self::NAME_COLOR,
                'text' => $name->text,
                'strike' => false,
            ];
        }

        $values = is_array($data['values'] ?? null) ? array_values($data['values']) : [];

        foreach (self::VALUE_TOPS as $index => $top) {
            $value = $values[$index] ?? null;

            if (! is_string($value)) {
                continue;
            }

            $fitted = $fitter->fit($value, DocumentFontWeight::Black, self::VALUE_SIZE, self::VALUE_WIDTH);
            $view['texts'][] = [
                'left' => self::VALUE_CENTER - self::VALUE_WIDTH / 2,
                'top' => $top,
                'width' => self::VALUE_WIDTH,
                'height' => (int) ceil(self::VALUE_SIZE),
                'align' => 'center',
                'weight' => DocumentFontWeight::Black->value,
                'size' => $fitted->size,
                'color' => $textColor ?? self::VALUE_COLOR,
                'text' => $fitted->text,
                'strike' => false,
            ];
        }

        return $view;
    }
}
