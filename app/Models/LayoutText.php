<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fixed text of a layout (D-124, D-202, D-518; F7-01): layout, key and language of App\Enums\
 * LayoutTextKey, with the text written in the documents. Changed by admin and manager from
 * "Contenuti › Testi dei layout"; the history is in the audit (C12).
 *
 * @property int $id
 * @property string $layout_code
 * @property string $key
 * @property string $language
 * @property string $body
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $updater
 */
final class LayoutText extends Model
{
    protected $guarded = ['id'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
