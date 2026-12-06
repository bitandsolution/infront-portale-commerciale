<?php

namespace App\Support\Content;

use App\Enums\LayoutTextKey;
use App\Models\LayoutText;
use Illuminate\Support\Carbon;

/**
 * Props of the page "Contenuti › Testi dei layout" (D-518; F7-01): the texts grouped by layout, each
 * with label, help, placeholders, maximum length, the text in force, the default and who changed it
 * last. System timestamps in Europe/Rome (C7).
 */
final class LayoutTextsPresenter
{
    private const TIMEZONE = 'Europe/Rome';

    /**
     * @return array<string, mixed>
     */
    public function page(): array
    {
        $rows = LayoutText::query()
            ->with('updater')
            ->where('language', LayoutTextKey::LANGUAGE)
            ->get()
            ->keyBy(fn (LayoutText $text): string => $text->layout_code.'.'.$text->key);

        $groups = [];

        foreach (LayoutTextKey::cases() as $key) {
            $row = $rows->get($key->value);
            $groups[$key->layoutCode()] ??= ['code' => $key->layoutCode(), 'label' => $key->group(), 'texts' => []];
            $groups[$key->layoutCode()]['texts'][] = [
                'name' => $key->field(),
                'label' => $key->label(),
                'help' => $key->help(),
                'placeholders' => $key->placeholders(),
                'maxLength' => $key->maxLength(),
                'body' => $row !== null ? $row->body : $key->defaultText(),
                'default' => $key->defaultText(),
                'updatedAt' => $row !== null && $row->updated_by !== null ? self::date($row->updated_at) : null,
                'updatedBy' => $row?->updater?->fullName(),
            ];
        }

        return [
            'groups' => array_values($groups),
            'saveUrl' => route('content.layout-texts.update'),
        ];
    }

    private static function date(Carbon $moment): string
    {
        return $moment->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i');
    }
}
