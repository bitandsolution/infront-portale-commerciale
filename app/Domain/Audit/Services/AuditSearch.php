<?php

namespace App\Domain\Audit\Services;

use App\Domain\Audit\Data\AuditFilters;
use App\Models\AuditEvent;
use App\Models\Builders\AuditEventBuilder;
use App\Models\Document;
use App\Models\Proposal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Reading of the audit trail for the audit page (M10 RB-A3, RB-A4; D-524): the newest first, with
 * the filters of AuditFilters. Read only, like the whole trail (RB-A1).
 *
 * The group filter (link "Audit di questa proposta" of the detail of a group) takes the events of
 * every variant of the group and of every document generated for it.
 */
final class AuditSearch
{
    /** Events per page of the audit page (D-524). */
    public const PER_PAGE = 50;

    /** Name of the page parameter in the address. */
    public const PAGE_NAME = 'pagina';

    /**
     * @return LengthAwarePaginator<int, AuditEvent>
     */
    public function search(AuditFilters $filters, int $page = 1): LengthAwarePaginator
    {
        return $this->query($filters)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], self::PAGE_NAME, max($page, 1));
    }

    /**
     * @return AuditEventBuilder<AuditEvent>
     */
    public function query(AuditFilters $filters): AuditEventBuilder
    {
        $query = AuditEvent::query();

        if ($filters->from !== null) {
            $query->where('occurred_at', '>=', $filters->from->startOfDay()->utc());
        }

        if ($filters->to !== null) {
            $query->where('occurred_at', '<', $filters->to->addDay()->startOfDay()->utc());
        }

        if ($filters->system) {
            $query->where('user_role', AuditEvent::SYSTEM);
        } elseif ($filters->userId !== null) {
            $query->where('user_id', $filters->userId);
        }

        if ($filters->area !== null) {
            $query->where('area', $filters->area->value);
        }

        if ($filters->action !== null) {
            $query->where('action', $filters->action->value);
        }

        if ($filters->objectType !== null) {
            $query->where('object_type', $filters->objectType);

            if ($filters->objectId !== null) {
                $query->where('object_id', $filters->objectId);
            }
        }

        if ($filters->groupId !== null) {
            $proposalIds = Proposal::query()->where('proposal_group_id', $filters->groupId)->pluck('id')->all();
            $documentIds = Document::query()->where('proposal_group_id', $filters->groupId)->pluck('id')->all();

            $query->where(
                /** @param AuditEventBuilder<AuditEvent> $events */
                function (AuditEventBuilder $events) use ($proposalIds, $documentIds): void {
                    $events->where(
                        /** @param AuditEventBuilder<AuditEvent> $proposals */
                        fn (AuditEventBuilder $proposals) => $proposals->where('object_type', 'proposal')->whereIn('object_id', $proposalIds === [] ? [0] : $proposalIds),
                    )->orWhere(
                        /** @param AuditEventBuilder<AuditEvent> $documents */
                        fn (AuditEventBuilder $documents) => $documents->where('object_type', 'document')->whereIn('object_id', $documentIds === [] ? [0] : $documentIds),
                    );
                },
            );
        }

        return $query;
    }
}
