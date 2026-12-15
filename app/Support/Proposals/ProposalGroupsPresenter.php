<?php

namespace App\Support\Proposals;

use App\Domain\Content\Services\DocumentComposer;
use App\Domain\Proposals\Data\AppliedDiscount;
use App\Domain\Proposals\Data\ApprovalReview;
use App\Domain\Proposals\Data\DiscountInput;
use App\Domain\Proposals\Data\DraftEvaluation;
use App\Domain\Proposals\Data\InventoryNeed;
use App\Domain\Proposals\Exceptions\ProposalsActionNotAllowed;
use App\Domain\Proposals\Services\ApprovalCheck;
use App\Domain\Proposals\Services\Discounts;
use App\Domain\Proposals\Services\DraftEvaluator;
use App\Domain\Proposals\Services\DraftRepricing;
use App\Domain\Proposals\Services\ReviewLock;
use App\Domain\Settings\Services\Settings;
use App\Enums\Ability;
use App\Enums\DiscountType;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\Document;
use App\Models\Proposal;
use App\Models\ProposalEvent;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\User;
use App\Support\Amounts;
use App\Support\Audit\AuditPresenter;
use App\Support\Text;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Props of the pages of a group of variants (D-395, D-396, D-408…D-412; DM-03a, DM-03b): the queue
 * "Da approvare" and the detail of a group, the same for admin, manager and the agent of the group.
 * Every number comes from the server: before the approval the variants are evaluated on the current
 * list and residuals (DraftEvaluator, ApprovalCheck), after it the frozen version is shown. Discounts,
 * availability and the actions of the review reach only admin and manager (D-011, D-086).
 */
final class ProposalGroupsPresenter
{
    private const TIMEZONE = 'Europe/Rome';

    /** The current document and the last replaced ones shown in the detail (DM-04). */
    private const DOCUMENTS_LIMIT = 10;

    public function __construct(
        private readonly DraftEvaluator $evaluator,
        private readonly ApprovalCheck $check,
        private readonly DraftRepricing $repricing,
        private readonly Discounts $discounts,
        private readonly DocumentComposer $composer,
        private readonly Settings $settings,
        private readonly ProposalVersionsPresenter $versions,
    ) {}

    /**
     * Status of a group: the one of its variants; with mixed statuses the approved one (after the
     * choice of the client, D-410), then the rejected one (a variant added to a rejected group), then
     * the draft.
     *
     * @param  Collection<int, Proposal>  $variants
     */
    public static function status(Collection $variants): ProposalStatus
    {
        return ProposalStatus::ofGroup($variants->map(fn (Proposal $variant): ProposalStatus => $variant->status));
    }

    /**
     * Tone of the status pill (never colour alone: the label is always written).
     */
    public static function tone(ProposalStatus $status): string
    {
        return match ($status) {
            ProposalStatus::Approved => 'success',
            ProposalStatus::Submitted, ProposalStatus::Rejected => 'notice',
            ProposalStatus::Draft, ProposalStatus::Cancelled, ProposalStatus::NotChosen => 'muted',
        };
    }

    /**
     * Rows of the queue "Da approvare" (M07 F-01): the oldest sending first, with the problems that
     * would block the approval now (ApprovalCheck, D-409).
     *
     * @param  Collection<int, ProposalGroup>  $groups  with proposals.season, proposals.workingVersion
     * @return list<array<string, mixed>>
     */
    public function queue(Collection $groups): array
    {
        $rows = [];

        foreach ($groups as $group) {
            /** @var Collection<int, Proposal> $variants */
            $variants = $group->proposals;
            $first = $variants->sortBy('variant_letter')->first();

            if (! $first instanceof Proposal) {
                continue;
            }

            $review = $this->check->review($variants);
            $many = $variants->count() > 1;

            $rows[] = [
                'id' => $group->id,
                'number' => $first->number,
                'title' => Text::get('proposals.label', ['number' => (string) $first->number]),
                'submittedAt' => self::moment($variants->max('submitted_at')),
                'client' => $group->client?->company_name,
                'agent' => $group->agent->first_name.' '.$group->agent->last_name,
                'variants' => $variants->count(),
                'clubs' => $this->clubNames($review),
                'totals' => array_map(fn (Proposal $variant): array => [
                    'letter' => $many ? $variant->variant_letter : null,
                    'total' => Amounts::italian(self::listTotal($review->evaluation($variant))),
                ], $review->variants),
                'problems' => $review->problems,
                // F5-01 (D-446): who is working the group.
                'lockedBy' => ($holder = ReviewLock::holderId($variants)) !== null ? ReviewLock::name($holder) : null,
                // F10-02 (D-534): the special request in evidence.
                'specialRequest' => $group->has_special_request,
                'url' => route('proposals.groups.show', $group),
            ];
        }

        return $rows;
    }

    /**
     * Rows of "Proposte › Tutte" (DM-03b): number, status, client, agent, season, clubs and totals of
     * every variant (the frozen version after the approval, the working one before); the final total
     * only where a discount was frozen. Nothing is evaluated again: the list is read only.
     *
     * @param  Collection<int, ProposalGroup>  $groups  with client, agent, season and the versions of the proposals
     * @return list<array<string, mixed>>
     */
    public function list(Collection $groups): array
    {
        $rows = [];

        foreach ($groups as $group) {
            /** @var Collection<int, Proposal> $variants */
            $variants = $group->proposals->sortBy('variant_letter')->values();
            $first = $variants->first();

            if (! $first instanceof Proposal) {
                continue;
            }

            $status = self::status($variants);
            $many = $variants->count() > 1;
            $clubs = [];
            $totals = [];

            foreach ($variants as $variant) {
                $version = self::frozenVersion($variant) ?? $variant->workingVersion;

                foreach ($version !== null ? $version->clubs : [] as $row) {
                    $clubs[$row->club_id] = $row->club->short_name;
                }

                $totals[] = [
                    'letter' => $many ? $variant->variant_letter : null,
                    'status' => $many ? $variant->status->label() : null,
                    'total' => Amounts::italian($version !== null ? $version->list_total : '0'),
                    'final' => $version !== null && $version->isFrozen() && $version->discount_type !== null && $version->final_total !== null ? Amounts::italian($version->final_total) : null,
                ];
            }

            $rows[] = [
                'id' => $group->id,
                'number' => $first->number,
                'status' => $status->value,
                'statusLabel' => $status->label(),
                'statusTone' => self::tone($status),
                'client' => $group->client?->company_name,
                'agent' => $group->agent->first_name.' '.$group->agent->last_name,
                'season' => $group->season?->code,
                'variants' => $variants->count(),
                'clubs' => implode(', ', $clubs),
                'totals' => $totals,
                'updatedAt' => self::moment($variants->max('updated_at')),
                'specialRequest' => $group->has_special_request,
                'url' => route('proposals.groups.show', $group),
            ];
        }

        return $rows;
    }

    /**
     * The filter of "Proposte › Tutte": every status a group can have, "" for all.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function statusOptions(): array
    {
        $options = [['value' => '', 'label' => Text::get('ui.proposals.all.status_all')]];

        foreach ([ProposalStatus::Submitted, ProposalStatus::Approved, ProposalStatus::Rejected, ProposalStatus::Draft, ProposalStatus::Cancelled] as $status) {
            $options[] = ['value' => $status->value, 'label' => $status->label()];
        }

        return $options;
    }

    /**
     * Detail of a group for its viewer (D-411): header, every variant with its summary (current
     * evaluation before the approval, frozen version after it), the history and the actions the
     * viewer can take. For admin and manager, while the group waits: prices changed since the sending
     * (D-409), availability of the group, discounts with their preview (D-408).
     *
     * @param  array<int, DiscountInput>  $discounts  typed discounts to preview, by proposal id
     * @param  array<int, string>  $discountErrors  by proposal id
     * @return array<string, mixed>
     */
    public function group(ProposalGroup $group, User $viewer, array $discounts = [], array $discountErrors = []): array
    {
        $variants = $group->proposals()
            ->with(['client.sector', 'season', 'workingVersion.clubs.seats', 'workingVersion.clubs.club', 'currentVersion', 'agent'])
            ->orderBy('variant_letter')
            ->get();
        /** @var Proposal $first */
        $first = $variants->first();
        $status = self::status($variants);
        $isAgent = $viewer->can('submit', $group);
        $isReviewer = $viewer->can('review', ProposalGroup::class);
        $waiting = $status === ProposalStatus::Submitted;
        $many = $variants->count() > 1;
        // F5-01 (D-446): who holds the lock of the work; another holder makes the page read only.
        $lockHolder = $waiting ? ReviewLock::holderId($variants) : null;
        $lockedByOther = $lockHolder !== null && $lockHolder !== $viewer->id;
        $review = $waiting && $isReviewer ? $this->check->review($variants) : null;
        $decidedBy = $first->decided_by !== null ? User::query()->find($first->decided_by) : null;
        $entries = [];
        $clubIds = [];

        foreach ($variants as $variant) {
            $frozen = self::frozenVersion($variant);
            $evaluation = $frozen === null ? ($review?->evaluation($variant) ?? $this->evaluator->evaluateProposal($variant)) : null;
            $draft = match (true) {
                $frozen !== null => ProposalsPresenter::frozen($variant, $frozen),
                $variant->workingVersion !== null => ProposalsPresenter::draft($variant, $variant->agent, $evaluation),
                default => null,
            };

            foreach (is_array($draft) && is_array($draft['clubs'] ?? null) ? $draft['clubs'] : [] as $club) {
                if (is_array($club) && is_int($club['clubId'] ?? null)) {
                    $clubIds[$club['clubId']] = true;
                }
            }

            $entries[] = [
                'id' => $variant->id,
                // F5-03 (D-461): the reason of a forced approval, for admin and manager.
                'forcedReason' => $isReviewer && $frozen !== null && $frozen->is_forced ? $frozen->forced_reason : null,
                'letter' => $many ? $variant->variant_letter : null,
                'number' => $variant->number,
                'status' => $variant->status->value,
                'statusLabel' => $variant->status->label(),
                'draft' => $draft,
                'editUrl' => $isAgent && $variant->isEditable() ? route('proposals.edit', ['proposal' => $variant, 'passo' => 5]) : null,
                // F5-02 (D-445): who holds the lock of the work changes the variant in review mode.
                'reviewUrl' => $isReviewer && $variant->status === ProposalStatus::Submitted && $lockHolder === $viewer->id
                    ? route('proposals.review.edit', ['proposal' => $variant, 'passo' => 4])
                    : null,
                // F5-04 (D-466, D-468): "Modifica" of an approved variant by the admin (a new version), the
                // changes in progress and the frozen versions.
                'revisionStartUrl' => $frozen !== null && $variant->workingVersion === null && $viewer->can('revise', $variant) ? route('proposals.revision.start', $variant) : null,
                'revisionUrl' => $frozen !== null && $variant->workingVersion !== null && $viewer->can('revise', $variant) ? route('proposals.revision.edit', ['proposal' => $variant, 'passo' => 4]) : null,
                'underRevision' => $frozen !== null && $variant->workingVersion !== null && $isReviewer,
                'versions' => $frozen !== null ? $this->versions->versions($variant, $isReviewer) : [],
                'repricing' => $isReviewer && $waiting && $evaluation !== null ? $this->repricing($variant, $evaluation) : null,
                'discount' => $isReviewer ? $this->discount($variant, $frozen, $evaluation, $discounts[$variant->id] ?? null, $discountErrors[$variant->id] ?? null) : null,
            ];
        }

        $documentType = DocumentType::forClubs(count($clubIds));
        // DM-04 (D-416) and F6-03 (D-503): what the document will lack, for who approves while it waits.
        $composition = $isReviewer && $waiting ? $this->composer->forGroup($group) : null;
        $allApproved = $variants->every(fn (Proposal $variant): bool => $variant->status === ProposalStatus::Approved);
        $chosen = $variants->contains(fn (Proposal $variant): bool => $variant->status === ProposalStatus::NotChosen)
            ? $variants->firstWhere('status', ProposalStatus::Approved)
            : null;

        return [
            'id' => $group->id,
            'number' => $first->number,
            'title' => Text::get('proposals.label', ['number' => (string) $first->number]),
            'client' => $group->client?->company_name,
            'season' => $group->season?->code,
            'agent' => $group->agent->first_name.' '.$group->agent->last_name,
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'statusTone' => self::tone($status),
            'documentLabel' => $documentType?->label(),
            'submittedAt' => self::moment($variants->max('submitted_at')),
            'decidedAt' => in_array($status, [ProposalStatus::Rejected, ProposalStatus::Approved], true) ? self::moment($first->decided_at) : null,
            'decidedBy' => in_array($status, [ProposalStatus::Rejected, ProposalStatus::Approved], true) && $decidedBy !== null ? $decidedBy->first_name.' '.$decidedBy->last_name : null,
            'rejectionReason' => $status === ProposalStatus::Rejected ? $first->last_rejection_reason : null,
            'chosenLetter' => $chosen instanceof Proposal ? $chosen->variant_letter : null,
            // F10-02 (D-534): the special request of the agent for everybody who sees the group; whoever
            // approves copies it into a custom slide while the group waits for approval.
            'specialRequest' => $group->specialRequest(),
            'specialRequestSlideUrl' => $group->specialRequest() !== null && $isReviewer && $waiting && ! $lockedByOther
                ? route('proposals.groups.custom-slides.special-request', $group)
                : null,
            'variants' => $entries,
            'availability' => $review !== null ? array_map(self::need(...), $review->needs) : null,
            'problems' => $review !== null ? $review->problems : [],
            'history' => $this->history($variants),
            // F8-01 (RB-A4, D-524): the admin opens the audit filtered on the variants of the group.
            'auditUrl' => $viewer->can(Ability::AuditView->value) ? AuditPresenter::groupUrl($group->id) : null,
            'document' => $this->document($group, $viewer, $status),
            'documentWarnings' => $composition !== null ? $composition->warnings : [],
            'documentKpiWarnings' => $composition !== null ? $composition->kpiWarnings() : [],
            'documentCoverageWarnings' => $composition !== null ? $composition->coverageWarnings() : [],
            'canSubmit' => $isAgent && $variants->every(fn (Proposal $variant): bool => $variant->isEditable()),
            'submitUrl' => route('proposals.groups.submit', $group),
            'reviewLock' => $lockHolder !== null ? [
                'holder' => ReviewLock::name($lockHolder),
                'since' => self::moment(ReviewLock::since($variants)),
                'mine' => ! $lockedByOther,
            ] : null,
            'canTakeOver' => $lockedByOther && $viewer->can('takeOverReview', ProposalGroup::class),
            'takeOverUrl' => route('proposals.groups.review.take-over', $group),
            'canRelease' => $isReviewer && $lockHolder === $viewer->id,
            'releaseUrl' => route('proposals.groups.review.release', $group),
            'canWithdraw' => $isAgent && $waiting,
            'withdrawBlocked' => $isAgent && $waiting && $lockHolder !== null,
            'withdrawUrl' => route('proposals.groups.withdraw', $group),
            'canReject' => $isReviewer && $waiting && ! $lockedByOther,
            'rejectUrl' => route('proposals.groups.reject', $group),
            'canApprove' => $isReviewer && $waiting && ! $lockedByOther,
            'approveUrl' => route('proposals.groups.approve', $group),
            // F5-03 (D-064, D-070, D-459): only quantities beyond the residual; the admin forces, the
            // manager reads that only the admin can.
            'forceable' => $review !== null && $review->canBeForced(),
            'canForce' => $review !== null && $review->canBeForced() && ! $lockedByOther && $viewer->can('force', ProposalGroup::class),
            'forceUrl' => route('proposals.groups.force', $group),
            'forceNeeds' => $review !== null && $review->canBeForced() ? array_map(self::forceNeed(...), $review->forceable()) : [],
            'forcedReasonMin' => $this->settings->forcedReasonMinLength(),
            'canChoose' => $isReviewer && $many && $allApproved,
            // F5-05 (D-095, D-447, D-469…D-473): cancellation by the admin, its reason for everybody who
            // sees the group (the agent too, D-472).
            'canCancel' => $viewer->can('cancel', ProposalGroup::class) && $variants->contains(fn (Proposal $variant): bool => $variant->status === ProposalStatus::Approved),
            'cancelUrl' => route('proposals.groups.cancel', $group),
            'cancelDiscardsRevision' => $variants->contains(fn (Proposal $variant): bool => $variant->status === ProposalStatus::Approved && $variant->workingVersion !== null),
            'cancellation' => $this->cancellation($variants),
            'chooseUrl' => route('proposals.groups.choose', $group),
            'backUrl' => match (true) {
                $isAgent => route('pages.proposals_mine'),
                $waiting => route('pages.proposals_pending'),
                default => route('pages.proposals_all'),
            },
            'backLabel' => Text::get(match (true) {
                $isAgent => 'ui.proposals.groups.back_mine',
                $waiting => 'ui.proposals.groups.back_pending',
                default => 'ui.proposals.groups.back_all',
            }),
        ];
    }

    /**
     * The PDF document of the group (DM-04): status, download, regeneration by the admin; the documents
     * of the versions replaced by a new version for everybody who sees the group, "Versione n ·
     * superata" (D-519, F7-05), the documents replaced by a regeneration for the admin only (D-205). The reason of a failure reaches admin and manager, who can
     * fix the library (D-416); the agent reads that the document is not ready.
     *
     * @return array<string, mixed>|null
     */
    private function document(ProposalGroup $group, User $viewer, ProposalStatus $status): ?array
    {
        $documents = $group->documents()->with(['file', 'group', 'supersededBy'])->limit(self::DOCUMENTS_LIMIT)->get();
        /** @var Document|null $current */
        $current = $documents->first(fn (Document $document): bool => $document->isCurrent());
        $canRegenerate = $viewer->can('regenerate', Document::class) && $status === ProposalStatus::Approved;

        if ($current === null && ! $canRegenerate) {
            return null;
        }

        return [
            'current' => $current !== null ? $this->documentEntry($current, $viewer) : null,
            'pending' => $current !== null && $current->status->isPending(),
            'canRegenerate' => $canRegenerate,
            // F5-05 (D-470): the PDF stays as it was; the portal says the proposal is cancelled.
            'cancelled' => $status === ProposalStatus::Cancelled,
            'regenerateUrl' => route('documents.regenerate', $group),
            'previous' => array_values($documents
                ->reject(fn (Document $document): bool => $document->isCurrent())
                ->filter(fn (Document $document): bool => $viewer->role === Role::Admin || $document->isOfSupersededVersion())
                ->map(fn (Document $document): array => $this->documentEntry($document, $viewer))
                ->all()),
        ];
    }

    /**
     * F5-05 (D-447, D-472): date, author and reason of the cancellation of the group.
     *
     * @param  Collection<int, Proposal>  $variants
     * @return array{at: string|null, by: string|null, reason: string|null}|null
     */
    private function cancellation(Collection $variants): ?array
    {
        $cancelled = $variants->first(fn (Proposal $variant): bool => $variant->status === ProposalStatus::Cancelled);

        if (! $cancelled instanceof Proposal) {
            return null;
        }

        $by = $cancelled->cancelled_by !== null ? User::query()->find($cancelled->cancelled_by) : null;

        return [
            'at' => self::moment($cancelled->cancelled_at),
            'by' => $by !== null ? $by->first_name.' '.$by->last_name : null,
            'reason' => $cancelled->cancel_reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function documentEntry(Document $document, User $viewer): array
    {
        $file = $document->isReady() ? $document->file : null;

        return [
            'id' => $document->id,
            'status' => $document->status->value,
            'statusLabel' => $document->status->label(),
            'statusTone' => match ($document->status) {
                DocumentStatus::Ready => 'success',
                DocumentStatus::Failed => 'notice',
                DocumentStatus::Queued, DocumentStatus::Generating => 'muted',
            },
            'type' => $document->document_type->label(),
            'error' => $document->status === DocumentStatus::Failed && $viewer->can('review', ProposalGroup::class) ? $document->last_error : null,
            'fileName' => $file?->downloadName(),
            'pages' => $document->page_count,
            'size' => $document->size_bytes !== null ? number_format($document->size_bytes / 1048576, 1, ',', '.') : null,
            'at' => self::moment($document->generated_at ?? $document->created_at),
            'downloadUrl' => $file !== null && $viewer->can('download', $document) ? route('files.download', $file) : null,
            // D-519: "Versione n · superata", or replaced by a regeneration (admin only, D-205).
            'archiveLabel' => match (true) {
                $document->isCurrent() => null,
                $document->isOfSupersededVersion() => Text::get('ui.proposals.document.superseded_version', ['version' => (string) ($document->versionNumber() ?? '')]),
                default => Text::get('ui.proposals.document.replaced_by_regeneration'),
            },
        ];
    }

    /**
     * The discount of a variant for admin and manager: frozen after the approval, otherwise the
     * typed one with its preview (D-408), calculated by the server (Discounts).
     *
     * @return array<string, mixed>
     */
    private function discount(Proposal $variant, ?ProposalVersion $frozen, ?DraftEvaluation $evaluation, ?DiscountInput $input, ?string $error): array
    {
        if ($frozen !== null) {
            $applied = $this->discounts->apply($frozen->list_total, $frozen->discount_type, $frozen->discount_value);

            return [...self::applied($applied), 'editable' => false, 'error' => null];
        }

        $listTotal = $evaluation !== null ? $evaluation->listTotal : '0.00';
        $input ??= new DiscountInput;
        $applied = null;

        if ($error === null) {
            try {
                $applied = $this->discounts->apply($listTotal, $input->type, $input->value);
            } catch (ProposalsActionNotAllowed $exception) {
                $error = $exception->getMessage();
            }
        }

        return [
            ...self::applied($applied ?? $this->discounts->apply($listTotal, null, null)),
            'type' => $input->type !== null ? $input->type->value : '',
            'value' => $input->value !== null ? Amounts::italian($input->value) : '',
            'editable' => $variant->status === ProposalStatus::Submitted,
            'error' => $error,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function applied(AppliedDiscount $applied): array
    {
        return [
            'type' => $applied->type !== null ? $applied->type->value : '',
            'value' => $applied->value !== null ? Amounts::italian($applied->value) : '',
            'hasDiscount' => ! $applied->isNone(),
            'listTotal' => Amounts::italian($applied->listTotal),
            'amount' => Amounts::italian($applied->amount),
            'percent' => Amounts::italian($applied->percent),
            'finalTotal' => Amounts::italian($applied->finalTotal),
            'label' => match ($applied->type) {
                DiscountType::Percent => Text::get('ui.proposals.approval.discount_percent_label', ['value' => Amounts::italian((string) $applied->value)]),
                DiscountType::Amount => Text::get('ui.proposals.approval.discount_amount_label', ['percent' => Amounts::italian($applied->percent)]),
                null => null,
            },
        ];
    }

    /**
     * D-409: the prices saved at the sending against the current ones ("da € X a € Y").
     *
     * @return array{clubs: list<array{name: string, text: string}>, total: string}|null
     */
    private function repricing(Proposal $variant, DraftEvaluation $evaluation): ?array
    {
        $version = $variant->workingVersion;

        return $version !== null
            ? ProposalsPresenter::repricing($this->repricing->compare($version->clubs, $version->list_total, $evaluation))
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function need(InventoryNeed $need): array
    {
        return [
            'club' => $need->club->name,
            'resource' => $need->name,
            'requested' => ApprovalCheck::quantity($need->resource, $need->requested),
            'remaining' => ApprovalCheck::quantity($need->resource, $need->remaining),
            'letters' => $need->letters !== [] ? implode(', ', $need->letters) : null,
            'covered' => $need->isCovered(),
        ];
    }

    /**
     * A resource beyond the residual in the confirmation of "Forza e approva" (F5-03): asked, residual
     * and residual after the approval (negative).
     *
     * @return array{club: string, resource: string, requested: string, remaining: string, after: string}
     */
    public static function forceNeed(InventoryNeed $need): array
    {
        return [
            'club' => $need->club->name,
            'resource' => $need->name,
            'requested' => ApprovalCheck::quantity($need->resource, $need->requested),
            'remaining' => ApprovalCheck::quantity($need->resource, $need->remaining),
            'after' => ($need->remainingAfter() < 0 ? '−' : '').ApprovalCheck::quantity($need->resource, abs($need->remainingAfter())),
        ];
    }

    /**
     * The frozen version of an approved or not chosen variant (D-198), null before the approval.
     */
    private static function frozenVersion(Proposal $variant): ?ProposalVersion
    {
        // F5-05 (D-468): also a cancelled variant shows its frozen version and its versions.
        return in_array($variant->status, [ProposalStatus::Approved, ProposalStatus::NotChosen, ProposalStatus::Cancelled], true) ? $variant->currentVersion : null;
    }

    /**
     * History of every variant of the group, the most recent first (M07 F-10, D-199).
     *
     * @param  Collection<int, Proposal>  $variants
     * @return list<array{at: string|null, variant: string|null, label: string, user: string, notes: string|null}>
     */
    private function history(Collection $variants): array
    {
        $letters = $variants->count() > 1 ? $variants->pluck('variant_letter', 'id') : collect();

        return array_values(ProposalEvent::query()
            ->whereIn('proposal_id', $variants->pluck('id'))
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (ProposalEvent $event): array => [
                'at' => self::moment($event->created_at),
                'variant' => is_string($letter = $letters->get($event->proposal_id)) ? $letter : null,
                'label' => $event->type->label(),
                'user' => $event->user->first_name.' '.$event->user->last_name,
                'notes' => $event->notes,
            ])
            ->all());
    }

    /**
     * Names of the clubs of the variants, without repetitions.
     */
    private function clubNames(ApprovalReview $review): string
    {
        $names = [];

        foreach ($review->evaluations as $evaluation) {
            foreach ($evaluation instanceof DraftEvaluation ? $evaluation->clubs : [] as $club) {
                $names[$club->club->id] = $club->club->short_name;
            }
        }

        return implode(', ', $names);
    }

    private static function listTotal(?DraftEvaluation $evaluation): string
    {
        return $evaluation !== null ? $evaluation->listTotal : '0';
    }

    private static function moment(mixed $moment): ?string
    {
        return $moment instanceof Carbon ? $moment->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i') : null;
    }
}
