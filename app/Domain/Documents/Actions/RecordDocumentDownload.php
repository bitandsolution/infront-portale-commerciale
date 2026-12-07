<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Audit\Data\AuditSubject;
use App\Domain\Audit\Services\AuditLog;
use App\Enums\AuditAction;
use App\Models\Document;
use App\Models\Proposal;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Download of a PDF document (M10 §4.1, D-524): one event "document.downloaded" every time a user
 * opens the PDF of a document, whatever the role. The permission is checked before, by the download
 * route (StoredFilePolicy, D-205, D-519). A PDF that belongs to no document (the samples of
 * documents:try) writes nothing.
 *
 * Fail-closed like every audit event (D-284): if the event cannot be written, the download fails.
 */
final class RecordDocumentDownload
{
    public function __construct(private readonly AuditLog $audit) {}

    public function handle(StoredFile $file, User $actor): void
    {
        $document = Document::query()->where('file_id', $file->id)->first();

        if ($document === null) {
            return;
        }

        DB::transaction(function () use ($document, $actor): void {
            $this->audit->record(
                AuditAction::DocumentDownloaded,
                $actor,
                AuditSubject::document($document, Proposal::query()->findOrFail($document->proposal_id)),
                [],
                [
                    'document_id' => $document->id,
                    'proposal_group_id' => $document->proposal_group_id,
                    'superseded' => $document->superseded_at !== null,
                ],
            );
        });
    }
}
