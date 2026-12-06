<?php

namespace App\Domain\Documents\Layouts;

use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Services\TextFitter;
use App\Enums\DocumentFontWeight;
use App\Enums\DocumentLayout;
use App\Support\Documents\DocumentNumbers;
use App\Support\Text;
use Carbon\CarbonInterface;
use Closure;

/**
 * KPI of the campaign (layout-dinamici §4.4, M09 F-03; F7-03): months and period of the campaign, the
 * teams, the home league matches and the LED spots of a variant, written on the slanted bands of the
 * background, and on the side the sentence of the matches and of the top matches, written all by the
 * system from the layout texts (D-518; never numbers inside a sentence of the background). One page
 * per variant, from its frozen version (D-198); with a condition on the competition only the clubs of
 * that competition (D-251). The text colour of the slide (D-250) replaces the white of the bands; the
 * sentence stays black.
 */
final class CampaignKpisLayout
{
    /**
     * Texts on the bands: key → [centre x, top, size].
     *
     * @var array<string, array{int, int, float}>
     */
    public const LINES = [
        'months' => [1038, 332, 53.3],
        'period' => [1038, 398, 26.7],
        'teams' => [993, 528, 53.3],
        'matches' => [952, 679, 53.3],
        'league' => [952, 746, 26.7],
        'spots' => [914, 830, 40.0],
        'spots_season' => [914, 883, 40.0],
        'spot_format' => [914, 942, 26.7],
    ];

    /** Width of the box of each text on the bands, centred on its x. */
    public const LINE_WIDTH = 760;

    public const TEXT_COLOR = '#FFFFFF';

    /** Box of the sentence of the matches [left, top, width, height]. */
    public const SENTENCE_BOX = [1250, 740, 600, 130];

    public const SENTENCE_SIZE = 33.3;

    public const SENTENCE_COLOR = '#000000';

    public const SENTENCE_LINE_HEIGHT = 1.2;

    /** Title of the variant ("Proposta A") above the sentence, when the document has two or more. */
    public const TITLE_TOP = 670;

    public const TITLE_SIZE = 32.0;

    /**
     * @param  int|null  $months  months of the campaign, null without matches
     * @param  string  $sentence  the sentence of the matches, already with its numbers
     * @param  string  $missing  the "n.d." of the layout texts (D-520)
     */
    public static function page(
        string $backgroundPath,
        ?int $months,
        ?CarbonInterface $start,
        ?CarbonInterface $end,
        int $teams,
        int $matches,
        int $spots,
        string $season,
        string $sentence,
        string $missing,
        ?string $title = null,
        ?string $textColor = null,
    ): LayoutPage {
        $period = $start !== null && $end !== null
            ? Text::get('documents.campaign_kpis.period', ['start' => self::month($start), 'end' => self::month($end)])
            : $missing;

        return new LayoutPage(DocumentLayout::CampaignKpis, $backgroundPath, [
            'lines' => [
                'months' => $months === null || $months < 1 ? $missing : ($months === 1
                    ? Text::get('documents.campaign_kpis.months_one')
                    : Text::get('documents.campaign_kpis.months', ['count' => DocumentNumbers::integer($months)])),
                'period' => $period,
                'teams' => $teams === 1 ? Text::get('documents.campaign_kpis.teams_one') : Text::get('documents.campaign_kpis.teams', ['count' => DocumentNumbers::integer($teams)]),
                'matches' => $matches === 1 ? Text::get('documents.campaign_kpis.matches_one') : Text::get('documents.campaign_kpis.matches', ['count' => DocumentNumbers::integer($matches)]),
                'league' => Text::get('documents.campaign_kpis.league'),
                'spots' => Text::get('documents.campaign_kpis.spots', ['count' => DocumentNumbers::integer($spots)]),
                'spots_season' => Text::get('documents.campaign_kpis.spots_season', ['season' => $season]),
                'spot_format' => Text::get('documents.campaign_kpis.spot_format'),
            ],
            'sentence' => $sentence,
            'title' => $title,
            'textColor' => $textColor ?? self::TEXT_COLOR,
        ]);
    }

    /** "Agosto 2027": the month in Italian with a capital letter and the year. */
    public static function month(CarbonInterface $date): string
    {
        return mb_convert_case($date->copy()->locale('it')->translatedFormat('F'), MB_CASE_TITLE).' '.$date->year;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(string): string  $asset
     * @return array{boxes: list<array<string, mixed>>, texts: list<array<string, mixed>>, logos: list<array<string, mixed>>}
     */
    public static function viewData(array $data, TextFitter $fitter, Closure $asset): array
    {
        $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];
        $color = is_string($data['textColor'] ?? null) ? $data['textColor'] : self::TEXT_COLOR;
        $view = ['boxes' => [], 'texts' => [], 'logos' => []];

        foreach (self::LINES as $key => [$center, $top, $size]) {
            $line = $lines[$key] ?? null;

            if (! is_string($line) || $line === '') {
                continue;
            }

            $fitted = $fitter->fit($line, DocumentFontWeight::Bold, $size, self::LINE_WIDTH);
            $view['texts'][] = self::text($center - self::LINE_WIDTH / 2, $top, self::LINE_WIDTH, (int) ceil($size), 'center', $fitted->size, $color, $fitted->text);
        }

        [$left, $top, $width, $height] = self::SENTENCE_BOX;
        $title = is_string($data['title'] ?? null) ? $data['title'] : null;

        if ($title !== null) {
            $fitted = $fitter->fit($title, DocumentFontWeight::Bold, self::TITLE_SIZE, $width);
            $view['texts'][] = self::text($left, self::TITLE_TOP, $width, (int) ceil(self::TITLE_SIZE), 'left', $fitted->size, self::SENTENCE_COLOR, $fitted->text);
        }

        $sentence = is_string($data['sentence'] ?? null) ? $data['sentence'] : '';
        [$sentenceLines, $size] = self::wrap($sentence, $fitter, self::SENTENCE_SIZE, $width, (int) floor($height / (self::SENTENCE_SIZE * self::SENTENCE_LINE_HEIGHT)));
        $lineHeight = $size * self::SENTENCE_LINE_HEIGHT;

        foreach ($sentenceLines as $index => $line) {
            $view['texts'][] = self::text($left, round($top + $index * $lineHeight, 1), $width, (int) ceil($lineHeight), 'left', $size, self::SENTENCE_COLOR, $line);
        }

        return $view;
    }

    /**
     * A text on at most $maxLines lines of $width: the size shrinks down to 70% (layout-dinamici §6.3),
     * then the last line is cut with "…".
     *
     * @return array{list<string>, float} lines and size
     */
    public static function wrap(string $text, TextFitter $fitter, float $size, float $width, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return [[], $size];
        }

        $maxLines = max(1, $maxLines);
        $minimum = round($size * TextFitter::MIN_RATIO, 1);

        for ($current = $size; $current >= $minimum; $current = round($current - 0.5, 1)) {
            $lines = self::lines($words, $fitter, $current, $width);

            if (count($lines) <= $maxLines) {
                return [$lines, $current];
            }
        }

        $lines = self::lines($words, $fitter, $minimum, $width);
        $kept = array_slice($lines, 0, $maxLines - 1);
        $rest = implode(' ', array_slice($lines, $maxLines - 1));
        $kept[] = $fitter->fit($rest, DocumentFontWeight::Bold, $minimum, $width)->text;

        return [$kept, $minimum];
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function lines(array $words, TextFitter $fitter, float $size, float $width): array
    {
        $lines = [];
        $line = '';

        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;

            if ($line !== '' && $fitter->width($candidate, DocumentFontWeight::Bold, $size) > $width * 0.97) {
                $lines[] = $line;
                $line = $word;

                continue;
            }

            $line = $candidate;
        }

        $lines[] = $line;

        return $lines;
    }

    /**
     * @return array<string, mixed>
     */
    private static function text(float|int $left, float|int $top, float|int $width, int $height, string $align, float $size, string $color, string $text): array
    {
        return [
            'left' => $left,
            'top' => $top,
            'width' => $width,
            'height' => $height,
            'align' => $align,
            'weight' => DocumentFontWeight::Bold->value,
            'size' => $size,
            'color' => $color,
            'text' => $text,
            'strike' => false,
        ];
    }
}
