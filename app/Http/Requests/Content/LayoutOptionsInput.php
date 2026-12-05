<?php

namespace App\Http\Requests\Content;

use App\Domain\Content\Data\LayoutOptions;
use App\Enums\DocumentLayout;
use App\Support\Text;
use Illuminate\Validation\Validator;

/**
 * Fields of the options of a layout in the form of a slide and in its preview (D-250, D-509…D-513):
 * layout_options[logo_left|logo_top|logo_width|logo_height|date_color|accent_color|text_color]. Every
 * field may be empty (default of the layout); the box of the logo is all four numbers or none, inside
 * the 1920×1080 slide, each side at least 50 px. The fields of other layouts are ignored.
 */
final class LayoutOptionsInput
{
    public const FIELD = 'layout_options';

    /** @var list<string> */
    public const BOX_FIELDS = ['logo_left', 'logo_top', 'logo_width', 'logo_height'];

    /** @var list<string> */
    public const COLOR_FIELDS = [LayoutOptions::DATE_COLOR, LayoutOptions::ACCENT_COLOR, LayoutOptions::TEXT_COLOR];

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $rules = [self::FIELD => ['nullable', 'array:'.implode(',', array_merge(self::BOX_FIELDS, self::COLOR_FIELDS))]];

        foreach (self::BOX_FIELDS as $field) {
            $rules[self::FIELD.'.'.$field] = ['nullable', 'integer', 'between:0,'.LayoutOptions::SLIDE_WIDTH];
        }

        foreach (self::COLOR_FIELDS as $field) {
            $rules[self::FIELD.'.'.$field] = ['nullable', 'string', 'regex:'.LayoutOptions::COLOR_PATTERN];
        }

        return $rules;
    }

    /**
     * The box of the logo: all four numbers or none, inside the slide, each side at least 50 px.
     *
     * @param  array<string, mixed>  $input
     */
    public static function check(Validator $validator, array $input, ?DocumentLayout $layout): void
    {
        if (! in_array(LayoutOptions::LOGO_BOX, LayoutOptions::keys($layout), true)) {
            return;
        }

        $values = self::boxValues($input);
        $filled = array_filter($values, fn (?string $value): bool => $value !== null);

        if ($filled === []) {
            return;
        }

        if (count($filled) !== count(self::BOX_FIELDS)) {
            $validator->errors()->add(self::FIELD.'.logo_box', Text::get('content.validation.logo_box_incomplete'));

            return;
        }

        if (LayoutOptions::box(array_values($values)) === null) {
            $validator->errors()->add(self::FIELD.'.logo_box', Text::get('content.validation.logo_box_outside', [
                'width' => (string) LayoutOptions::SLIDE_WIDTH,
                'height' => (string) LayoutOptions::SLIDE_HEIGHT,
                'min' => (string) LayoutOptions::MIN_BOX,
            ]));
        }
    }

    /**
     * The options of the layout from validated input.
     *
     * @param  array<string, mixed>  $input
     */
    public static function options(array $input, ?DocumentLayout $layout): LayoutOptions
    {
        $values = self::boxValues($input);

        return LayoutOptions::fromArray([
            LayoutOptions::LOGO_BOX => in_array(null, $values, true) ? null : array_values($values),
            LayoutOptions::DATE_COLOR => $input[LayoutOptions::DATE_COLOR] ?? null,
            LayoutOptions::ACCENT_COLOR => $input[LayoutOptions::ACCENT_COLOR] ?? null,
            LayoutOptions::TEXT_COLOR => $input[LayoutOptions::TEXT_COLOR] ?? null,
        ], $layout);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     */
    private static function boxValues(array $input): array
    {
        $values = [];

        foreach (self::BOX_FIELDS as $field) {
            $value = $input[$field] ?? null;
            $values[$field] = is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        }

        return $values;
    }
}
