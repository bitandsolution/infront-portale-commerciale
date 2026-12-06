<?php

namespace App\Domain\Documents\Layouts;

use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentFontWeight;
use App\Enums\DocumentLayout;
use App\Support\Documents\DocumentNumbers;
use Closure;

/**
 * KPI of a club (layout-dinamici §4.6, M09 F-03; F7-04): the six club KPI of D-108 on the standard
 * 3 × 2 grid, in the accent colour (the colour of the club by default, D-250), and at the foot of the
 * page the note of the sources and periods of the values shown (D-203), from the layout texts
 * (D-518). Icons and labels are in the background (D-516). A missing value is the "n.d." of the
 * layout texts (D-520). The text colour of the slide colours the note.
 */
final class ClubKpisLayout
{
    /** KPI of the grid, row by row from the top left. */
    public const KPI_CODES = ['FANBASE_ITALY', 'AVERAGE_MATCH_FANS', 'ANNUAL_ATTENDANCE', 'HOME_AUDIENCE', 'DEDICATED_BROADCASTS', 'SEASON_TICKETS'];

    /** Left of the value boxes of a row. */
    public const COLUMN_LEFTS = [140, 710, 1280];

    /** Top of the value boxes of each row. */
    public const ROW_TOPS = [360, 700];

    public const VALUE_WIDTH = 500;

    public const VALUE_HEIGHT = 110;

    public const VALUE_SIZE = 72.0;

    /** Value colour without the colour of the club nor an option. */
    public const VALUE_COLOR = '#000000';

    /** Box of the note of the sources [left, top, width, height]. */
    public const NOTE_BOX = [75, 1000, 1770, 40];

    public const NOTE_SIZE = 16.0;

    public const NOTE_COLOR = '#333333';

    /**
     * @param  list<int|null>  $values  in the order of KPI_CODES, null when the club has no value
     * @param  string  $note  the note of the sources, already with them; empty without values
     * @param  string  $missing  the "n.d." of the layout texts (D-520)
     */
    public static function page(string $backgroundPath, array $values, string $note, string $missing, ?string $accentColor = null, ?string $textColor = null): LayoutPage
    {
        return new LayoutPage(DocumentLayout::ClubKpis, $backgroundPath, [
            'values' => array_map(fn (?int $value): string => $value === null ? $missing : DocumentNumbers::kpi($value), $values),
            'note' => $note,
            'accentColor' => $accentColor ?? self::VALUE_COLOR,
            'textColor' => $textColor ?? self::NOTE_COLOR,
        ]);
    }

    /**
     * "Source (period)" of the values, each once, in the order of the grid, joined by " · ".
     *
     * @param  list<array{source: string, period: string}>  $sources
     */
    public static function sources(array $sources): string
    {
        $items = [];

        foreach ($sources as $source) {
            $item = trim($source['source']).($source['period'] !== '' ? ' ('.trim($source['period']).')' : '');
            $items[$item] = $item;
        }

        return implode(' · ', array_values($items));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(string): string  $asset
     * @return array{boxes: list<array<string, mixed>>, texts: list<array<string, mixed>>, logos: list<array<string, mixed>>}
     */
    public static function viewData(array $data, TextFitter $fitter, Closure $asset): array
    {
        $values = is_array($data['values'] ?? null) ? array_values($data['values']) : [];
        $accent = is_string($data['accentColor'] ?? null) ? $data['accentColor'] : self::VALUE_COLOR;
        $color = is_string($data['textColor'] ?? null) ? $data['textColor'] : self::NOTE_COLOR;
        $view = ['boxes' => [], 'texts' => [], 'logos' => []];

        foreach (self::KPI_CODES as $index => $code) {
            $value = $values[$index] ?? null;

            if (! is_string($value)) {
                continue;
            }

            $left = self::COLUMN_LEFTS[$index % 3];
            $top = self::ROW_TOPS[intdiv($index, 3)];
            $fitted = $fitter->fit($value, DocumentFontWeight::Black, self::VALUE_SIZE, self::VALUE_WIDTH);
            $view['texts'][] = self::text(
                $left,
                $top + (int) round((self::VALUE_HEIGHT - self::VALUE_SIZE) / 2),
                self::VALUE_WIDTH,
                (int) ceil(self::VALUE_SIZE),
                'center',
                DocumentFontWeight::Black,
                $fitted->size,
                $accent,
                $fitted->text,
            );
        }

        $note = is_string($data['note'] ?? null) ? $data['note'] : '';

        if ($note !== '') {
            [$left, $top, $width, $height] = self::NOTE_BOX;
            $fitted = $fitter->fit($note, DocumentFontWeight::Regular, self::NOTE_SIZE, $width);
            $view['texts'][] = self::text($left, $top, $width, $height, 'left', DocumentFontWeight::Regular, $fitted->size, $color, $fitted->text);
        }

        return $view;
    }

    /**
     * @return array<string, mixed>
     */
    private static function text(int $left, int $top, int $width, int $height, string $align, DocumentFontWeight $weight, float $size, string $color, string $text): array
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
