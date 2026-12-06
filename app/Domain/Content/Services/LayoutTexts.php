<?php

namespace App\Domain\Content\Services;

use App\Enums\LayoutTextKey;
use App\Models\LayoutText;

/**
 * The fixed texts of the layouts for the documents (D-124, D-202, D-518; F7-01): the text saved in
 * layout_texts, or the default of lang/it/documents.php when the row is missing. Read once per
 * instance: a document is built with the texts in force when its generation starts, and the
 * documents already generated never change (D-518).
 */
final class LayoutTexts
{
    /** @var array<string, string>|null */
    private ?array $saved = null;

    public function get(LayoutTextKey $key): string
    {
        return $this->saved()[$key->value] ?? $key->defaultText();
    }

    /**
     * The text with its placeholders replaced, e.g. ['{partite}' => '38'].
     *
     * @param  array<string, string>  $values
     */
    public function render(LayoutTextKey $key, array $values): string
    {
        return strtr($this->get($key), $values);
    }

    /**
     * @return array<string, string>
     */
    private function saved(): array
    {
        if ($this->saved === null) {
            $this->saved = [];

            foreach (LayoutText::query()->where('language', LayoutTextKey::LANGUAGE)->get() as $text) {
                $this->saved[$text->layout_code.'.'.$text->key] = $text->body;
            }
        }

        return $this->saved;
    }
}
