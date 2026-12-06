<?php

namespace App\Models;

use App\Enums\DocumentNotification;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A generated document of a group of variants (M09; D-120, D-204, D-205, D-413; DM-04): one row per
 * generation. The current one has superseded_at null; a regeneration replaces it and the old row
 * stays, downloadable by the admin only (D-205). The last document of a version replaced by a new
 * version stays downloadable by everybody who sees the group (D-519, F7-05). kpi_snapshot and page_model keep what the PDF was
 * made of (D-111, D-204).
 *
 * @property int $id
 * @property int $proposal_group_id
 * @property int $proposal_id
 * @property int $proposal_version_id
 * @property DocumentType $document_type
 * @property string $format
 * @property string $language
 * @property DocumentStatus $status
 * @property DocumentNotification|null $pending_notification
 * @property int $attempts
 * @property string|null $last_error
 * @property int|null $file_id
 * @property int|null $page_count
 * @property int|null $size_bytes
 * @property array<string, mixed>|null $kpi_snapshot
 * @property array<string, mixed>|null $page_model
 * @property int|null $generated_by
 * @property Carbon|null $generated_at
 * @property Carbon|null $superseded_at
 * @property int|null $superseded_by_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ProposalGroup $group
 * @property-read StoredFile|null $file
 * @property-read User|null $generatedBy
 * @property-read Document|null $supersededBy
 */
final class Document extends Model
{
    public const FORMAT_PDF = 'pdf';

    public const LANGUAGE = 'it';

    protected $guarded = ['id', 'current_slot'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'status' => DocumentStatus::class,
            'pending_notification' => DocumentNotification::class,
            'attempts' => 'integer',
            'page_count' => 'integer',
            'size_bytes' => 'integer',
            'kpi_snapshot' => 'array',
            'page_model' => 'array',
            'generated_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    public function isCurrent(): bool
    {
        return $this->superseded_at === null;
    }

    public function isReady(): bool
    {
        return $this->status === DocumentStatus::Ready && $this->file_id !== null;
    }

    /**
     * D-519: a ready document replaced by the document of a new version (or of the approval), not by
     * a regeneration of the admin: the document of a version that is no longer current, downloadable
     * by everybody who sees the group. A document replaced by a regeneration stays for the admin only
     * (D-205). The documents of a new version and of the approval have no author (D-422).
     */
    public function isOfSupersededVersion(): bool
    {
        return ! $this->isCurrent()
            && $this->isReady()
            && $this->supersededBy !== null
            && $this->supersededBy->generated_by === null;
    }

    /**
     * The version of the document (D-519): the highest version number of its variants in the page
     * model, null for a document never generated.
     */
    public function versionNumber(): ?int
    {
        $variants = is_array($this->page_model['variants'] ?? null) ? $this->page_model['variants'] : [];
        $numbers = [];

        foreach ($variants as $variant) {
            if (is_array($variant) && is_int($variant['version'] ?? null)) {
                $numbers[] = $variant['version'];
            }
        }

        return $numbers === [] ? null : max($numbers);
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'superseded_by_id');
    }

    /**
     * @return BelongsTo<ProposalGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ProposalGroup::class, 'proposal_group_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
