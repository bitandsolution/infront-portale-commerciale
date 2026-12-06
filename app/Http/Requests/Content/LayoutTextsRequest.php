<?php

namespace App\Http\Requests\Content;

use App\Enums\Ability;
use App\Enums\LayoutTextKey;
use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Fixed texts of the layouts (D-518; F7-01): texts[<name>] for every text of LayoutTextKey, e.g.
 * texts[vat_note]. A text is required, within the size of its box and with all its placeholders.
 * Unknown names are ignored.
 */
class LayoutTextsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Ability::ContentManage->value) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = ['texts' => ['required', 'array']];

        foreach (LayoutTextKey::cases() as $key) {
            $rules['texts.'.$key->field()] = ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($key): void {
                $body = trim((string) $value);

                if (mb_strlen($body) > $key->maxLength()) {
                    $fail(Text::get('content.layout_texts.validation.max', ['max' => (string) $key->maxLength()]));

                    return;
                }

                $missing = array_values(array_filter($key->placeholders(), fn (string $placeholder): bool => ! str_contains($body, $placeholder)));

                if ($missing !== []) {
                    $fail(Text::get('content.layout_texts.validation.placeholders', ['placeholders' => implode(', ', $missing)]));
                }
            }];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [];

        foreach (LayoutTextKey::cases() as $key) {
            $messages['texts.'.$key->field().'.required'] = Text::get('content.layout_texts.validation.required');
        }

        return $messages;
    }

    /**
     * LayoutTextKey value → text, for UpdateLayoutTexts.
     *
     * @return array<string, string>
     */
    public function bodies(): array
    {
        $bodies = [];

        foreach (LayoutTextKey::cases() as $key) {
            $bodies[$key->value] = trim((string) $this->input('texts.'.$key->field()));
        }

        return $bodies;
    }
}
