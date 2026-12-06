<?php

namespace App\Domain\Content\Data;

use App\Enums\DocumentLayout;

/**
 * Controlled options of a dynamic slide (D-250, D-487, D-509…D-513), saved in slides.layout_options:
 * - cover: the box of the logo of the client [left, top, width, height] in px on the 1920×1080 slide
 *   and the colour of the date (no text colour, D-509);
 * - club recap: the accent colour (header and title of the variant; the primary colour of the club by
 *   default) and the colour of the texts on white (D-510);
 * - network recap: the colour of the texts on white;
 * - clubs involved, network KPI and digital key figures (F7-02, F7-03): the colour of all their texts;
 * - KPI of the campaign (F7-03): the colour of the texts on the bands (white by default).
 * - KPI of the club (F7-04): the accent colour of the values (the colour of the club by default) and
 *   the colour of the note of the sources; digital club: the accent colour of the total and the colour
 *   of the other values.
 * An option left empty is null and takes the default of the layout (layout-dinamici §3). Colours are
 * "#RRGGBB" in capitals.
 */
final readonly class LayoutOptions
{
    public const LOGO_BOX = 'logo_box';

    public const DATE_COLOR = 'date_color';

    public const ACCENT_COLOR = 'accent_color';

    public const TEXT_COLOR = 'text_color';

    public const SLIDE_WIDTH = 1920;

    public const SLIDE_HEIGHT = 1080;

    /** Smallest side of the box of the logo, in px. */
    public const MIN_BOX = 50;

    public const COLOR_PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    /**
     * @param  array{int, int, int, int}|null  $logoBox  [left, top, width, height]
     */
    public function __construct(
        public ?array $logoBox = null,
        public ?string $dateColor = null,
        public ?string $accentColor = null,
        public ?string $textColor = null,
    ) {}

    /**
     * Options a layout accepts (D-509, D-510); none for the other layouts.
     *
     * @return list<string>
     */
    public static function keys(?DocumentLayout $layout): array
    {
        return match ($layout) {
            DocumentLayout::Cover => [self::LOGO_BOX, self::DATE_COLOR],
            DocumentLayout::ClubRecap, DocumentLayout::ClubKpis, DocumentLayout::DigitalClub => [self::ACCENT_COLOR, self::TEXT_COLOR],
            DocumentLayout::NetworkRecap, DocumentLayout::InvolvedClubs, DocumentLayout::NetworkKpis, DocumentLayout::CampaignKpis, DocumentLayout::DigitalFigures => [self::TEXT_COLOR],
            default => [],
        };
    }

    public static function hasOptions(?DocumentLayout $layout): bool
    {
        return self::keys($layout) !== [];
    }

    /**
     * Options saved on a slide, keeping only the ones of its layout and only valid values: a value
     * that is not valid any more is ignored, so the layout uses its default.
     *
     * @param  array<string, mixed>|null  $values
     */
    public static function fromArray(?array $values, ?DocumentLayout $layout): self
    {
        $keys = self::keys($layout);
        $values ??= [];
        $box = $values[self::LOGO_BOX] ?? null;

        return new self(
            logoBox: in_array(self::LOGO_BOX, $keys, true) ? self::box($box) : null,
            dateColor: in_array(self::DATE_COLOR, $keys, true) ? self::color($values[self::DATE_COLOR] ?? null) : null,
            accentColor: in_array(self::ACCENT_COLOR, $keys, true) ? self::color($values[self::ACCENT_COLOR] ?? null) : null,
            textColor: in_array(self::TEXT_COLOR, $keys, true) ? self::color($values[self::TEXT_COLOR] ?? null) : null,
        );
    }

    /**
     * The value to save: only the options set, null when every option takes its default.
     *
     * @return array<string, string|list<int>>|null
     */
    public function toArray(): ?array
    {
        $values = array_filter([
            self::LOGO_BOX => $this->logoBox,
            self::DATE_COLOR => $this->dateColor,
            self::ACCENT_COLOR => $this->accentColor,
            self::TEXT_COLOR => $this->textColor,
        ], fn (mixed $value): bool => $value !== null);

        return $values === [] ? null : $values;
    }

    /**
     * One string for the audit events, e.g. "logo_box: 40, 520, 560×190; date_color: #FFFFFF", null
     * without options.
     */
    public function auditValue(): ?string
    {
        $parts = [];

        if ($this->logoBox !== null) {
            [$left, $top, $width, $height] = $this->logoBox;
            $parts[] = self::LOGO_BOX.": {$left}, {$top}, {$width}×{$height}";
        }

        foreach ([self::DATE_COLOR => $this->dateColor, self::ACCENT_COLOR => $this->accentColor, self::TEXT_COLOR => $this->textColor] as $key => $color) {
            if ($color !== null) {
                $parts[] = "{$key}: {$color}";
            }
        }

        return $parts === [] ? null : implode('; ', $parts);
    }

    /**
     * A box inside the slide, each side at least MIN_BOX; null otherwise.
     *
     * @return array{int, int, int, int}|null
     */
    public static function box(mixed $value): ?array
    {
        if (! is_array($value) || count($value) !== 4) {
            return null;
        }

        $numbers = [];

        foreach (array_values($value) as $number) {
            if (! is_int($number) && ! (is_string($number) && ctype_digit($number))) {
                return null;
            }

            $numbers[] = (int) $number;
        }

        [$left, $top, $width, $height] = $numbers;

        if ($width < self::MIN_BOX || $height < self::MIN_BOX
            || $left + $width > self::SLIDE_WIDTH || $top + $height > self::SLIDE_HEIGHT) {
            return null;
        }

        return [$left, $top, $width, $height];
    }

    /**
     * A colour "#RRGGBB" in capitals, null otherwise.
     */
    public static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::COLOR_PATTERN, $value) === 1 ? strtoupper($value) : null;
    }
}
