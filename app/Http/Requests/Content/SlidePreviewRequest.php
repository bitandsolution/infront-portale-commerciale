<?php

namespace App\Http\Requests\Content;

use App\Domain\Content\Data\LayoutOptions;
use App\Models\Slide;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Preview of the options of the layout of a dynamic slide (D-512): the values of the form, not yet
 * saved, in the query string (layout_options[...]). Who may change the slide may preview it.
 */
class SlidePreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $slide = $this->route('slide');

        return $slide instanceof Slide && ($this->user()?->can('update', $slide) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return LayoutOptionsInput::rules();
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                LayoutOptionsInput::check($validator, $this->optionsInput(), $this->slide()->layout_code);
            }
        }];
    }

    public function slide(): Slide
    {
        /** @var Slide $slide */
        $slide = $this->route('slide');

        return $slide;
    }

    public function layoutOptions(): LayoutOptions
    {
        return LayoutOptionsInput::options($this->optionsInput(), $this->slide()->layout_code);
    }

    /**
     * @return array<string, mixed>
     */
    private function optionsInput(): array
    {
        $input = $this->input(LayoutOptionsInput::FIELD);
        $values = [];

        foreach (is_array($input) ? $input : [] as $field => $value) {
            if (is_string($field)) {
                $values[$field] = $value;
            }
        }

        return $values;
    }
}
