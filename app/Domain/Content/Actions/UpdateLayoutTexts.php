<?php

namespace App\Domain\Content\Actions;

use App\Domain\Audit\Data\AuditSubject;
use App\Domain\Audit\Services\AuditLog;
use App\Domain\Content\Exceptions\ContentActionNotAllowed;
use App\Enums\AuditAction;
use App\Enums\LayoutTextKey;
use App\Models\LayoutText;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Fixed texts of the layouts, saved together from "Contenuti › Testi dei layout" (D-124, D-202,
 * D-518; F7-01): admin and manager, Italian only.
 *
 * - A text is trimmed; an empty text, a text longer than its box or without one of its placeholders
 *   is refused (the FormRequest says it under the field first).
 * - Only changed texts are written; a text equal to the one in force (saved or default) is skipped.
 * - One audit event layout_text.updated per changed text, with the text before and after.
 *
 * Returns the number of texts changed. Documents already generated never change (D-518).
 */
final class UpdateLayoutTexts
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @param  array<string, string>  $bodies  LayoutTextKey value → text
     */
    public function handle(array $bodies, User $actor): int
    {
        return DB::transaction(function () use ($bodies, $actor): int {
            $rows = LayoutText::query()
                ->where('language', LayoutTextKey::LANGUAGE)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (LayoutText $text): string => $text->layout_code.'.'.$text->key);
            $changed = 0;

            foreach ($bodies as $value => $body) {
                $key = LayoutTextKey::tryFrom($value);

                if ($key === null) {
                    throw ContentActionNotAllowed::layoutTextUnknown();
                }

                $body = trim($body);

                if (! self::isValid($key, $body)) {
                    throw ContentActionNotAllowed::layoutTextInvalid($key->label());
                }

                $row = $rows->get($key->value);
                $old = $row !== null ? $row->body : $key->defaultText();

                if ($old === $body) {
                    continue;
                }

                if ($row === null) {
                    $row = LayoutText::query()->create([
                        'layout_code' => $key->layoutCode(),
                        'key' => $key->key(),
                        'language' => LayoutTextKey::LANGUAGE,
                        'body' => $body,
                        'updated_by' => $actor->id,
                    ]);
                } else {
                    $row->fill(['body' => $body, 'updated_by' => $actor->id])->save();
                }

                $this->audit->record(
                    AuditAction::LayoutTextUpdated,
                    $actor,
                    AuditSubject::layoutText($row, $key),
                    ['body' => $old],
                    ['body' => $body],
                );
                $changed++;
            }

            return $changed;
        });
    }

    /** Not empty, within the length of its box, with all its placeholders. */
    public static function isValid(LayoutTextKey $key, string $body): bool
    {
        if ($body === '' || mb_strlen($body) > $key->maxLength()) {
            return false;
        }

        foreach ($key->placeholders() as $placeholder) {
            if (! str_contains($body, $placeholder)) {
                return false;
            }
        }

        return true;
    }
}
