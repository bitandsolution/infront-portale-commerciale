<?php

namespace App\Http\Requests\Settings;

use App\Enums\SettingKey;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Settings page (PR-07): one value per editable key, inside its allowed range (SettingKey::range),
 * or one of its allowed strings (the time of the daily digest, D-542; RN-01). The fixed keys are
 * not part of the form and are never validated, so a value sent for them does not reach the Action.
 */
class UpdateSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (SettingKey::editable() as $key) {
            $range = $key->range();

            $rules[$key->value] = $range !== null
                ? ['required', 'integer', 'between:'.$range[0].','.$range[1]]
                : ['required', 'string', 'in:'.implode(',', $key->allowedStrings() ?? [])];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (SettingKey::editable() as $key) {
            $attributes[$key->value] = $key->label();
        }

        return $attributes;
    }

    /**
     * New values by key: integers, or the string of the keys without a range.
     *
     * @return array<string, int|string>
     */
    public function values(): array
    {
        $values = [];

        foreach (SettingKey::editable() as $key) {
            $values[$key->value] = $key->range() !== null
                ? $this->integer($key->value)
                : $this->string($key->value)->toString();
        }

        return $values;
    }
}
