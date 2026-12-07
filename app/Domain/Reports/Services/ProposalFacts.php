<?php

namespace App\Domain\Reports\Services;

use App\Domain\Reports\Data\GroupFact;
use App\Domain\Reports\Data\ReportFilters;
use App\Enums\ProposalStatus;
use App\Enums\ReportDateBasis;
use App\Models\Proposal;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The proposals of a season as the reports count them (M10 §5; D-522): one GroupFact per group of
 * variants, with its status (ProposalStatus::ofGroup), its dates and the totals of its frozen
 * versions (RB-R2). Every report on the proposals (R-01, R-02, R-03, R-05, R-06) starts from here,
 * so the rules of D-522 have one implementation.
 *
 * Filters: season (always), agent, club (a club in any version of any variant of the group), period
 * on the creation of the group (its first variant) or on the approval (groups approved or cancelled
 * after the approval only), status of the group. The cancelled groups are left out unless asked for
 * (RB-R3) or filtered by status.
 */
final class ProposalFacts
{
    public const TIMEZONE = 'Europe/Rome';

    /**
     * @return list<GroupFact>
     */
    public function for(ReportFilters $filters): array
    {
        $proposals = Proposal::query()
            ->where('season_id', $filters->season->id)
            ->whereNotNull('proposal_group_id')
            ->when($filters->agentId !== null, fn (Builder $query) => $query->where('agent_id', $filters->agentId))
            ->when($filters->clubId !== null, fn (Builder $query) => $query->whereIn('proposal_group_id', DB::table('proposals')
                ->join('proposal_versions', 'proposal_versions.proposal_id', '=', 'proposals.id')
                ->join('proposal_version_clubs', 'proposal_version_clubs.proposal_version_id', '=', 'proposal_versions.id')
                ->where('proposal_version_clubs.club_id', $filters->clubId)
                ->select('proposals.proposal_group_id')))
            ->with(['currentVersion:id,proposal_id,list_total,final_total,commodity_sector_id', 'client:id,commodity_sector_id'])
            ->orderBy('proposal_group_id')
            ->orderBy('variant_letter')
            ->get();

        $facts = [];

        foreach ($proposals->groupBy('proposal_group_id') as $variants) {
            /** @var non-empty-list<Proposal> $list */
            $list = array_values($variants->all());
            $fact = $this->fact($list);

            if ($this->keeps($fact, $filters)) {
                $facts[] = $fact;
            }
        }

        return $facts;
    }

    /**
     * @param  non-empty-list<Proposal>  $variants
     */
    private function fact(array $variants): GroupFact
    {
        $status = ProposalStatus::ofGroup(array_map(fn (Proposal $variant): ProposalStatus => $variant->status, $variants));
        $approved = array_values(array_filter($variants, fn (Proposal $variant): bool => $variant->status === ProposalStatus::Approved));
        $cancelled = array_values(array_filter($variants, fn (Proposal $variant): bool => $variant->status === ProposalStatus::Cancelled));
        $awaitingChoice = $status === ProposalStatus::Approved && count($approved) > 1;
        $sold = $status === ProposalStatus::Approved && count($approved) === 1 ? $approved[0] : null;

        $decided = array_filter(
            $variants,
            fn (Proposal $variant): bool => in_array($variant->status, [ProposalStatus::Approved, ProposalStatus::Cancelled, ProposalStatus::NotChosen], true) && $variant->decided_at !== null,
        );
        $approvedAt = in_array($status, [ProposalStatus::Approved, ProposalStatus::Cancelled], true) && $decided !== []
            ? self::local(min(array_map(fn (Proposal $variant): Carbon => $variant->decided_at ?? $variant->created_at, $decided)))
            : null;

        $finals = array_map(fn (Proposal $variant): ?string => $variant->currentVersion?->final_total, $approved);

        return new GroupFact(
            groupId: (int) $variants[0]->proposal_group_id,
            number: min(array_map(fn (Proposal $variant): int => $variant->number, $variants)),
            agentId: $variants[0]->agent_id,
            status: $status,
            createdAt: self::local(min(array_map(fn (Proposal $variant): Carbon => $variant->created_at, $variants))),
            approvedAt: $approvedAt,
            soldList: $sold?->currentVersion?->list_total,
            soldFinal: $sold?->currentVersion?->final_total,
            awaitingChoice: $awaitingChoice,
            maxFinal: $awaitingChoice ? self::max(array_filter($finals, fn (?string $final): bool => $final !== null)) : null,
            cancelledFinal: $status === ProposalStatus::Cancelled && $cancelled !== [] ? $cancelled[0]->currentVersion?->final_total : null,
            clientId: $variants[0]->client_id,
            soldVersionId: $sold?->currentVersion?->id,
            sectorId: self::sector($variants),
        );
    }

    private function keeps(GroupFact $fact, ReportFilters $filters): bool
    {
        if ($filters->status !== null && $fact->status !== $filters->status) {
            return false;
        }

        if ($fact->status === ProposalStatus::Cancelled && ! $filters->withCancelled && $filters->status !== ProposalStatus::Cancelled) {
            return false;
        }

        if ($filters->from === null && $filters->to === null) {
            return true;
        }

        $date = $filters->dateBasis === ReportDateBasis::Approved ? $fact->approvedAt : $fact->createdAt;

        if ($date === null) {
            return false;
        }

        $day = $date->startOfDay();

        return ($filters->from === null || $day->gte($filters->from->startOfDay()))
            && ($filters->to === null || $day->lte($filters->to->startOfDay()));
    }

    /**
     * The sector frozen at the approval on the version of the first variant that has one (the
     * versions of a group share the client, D-396); otherwise the sector of the client now.
     *
     * @param  non-empty-list<Proposal>  $variants
     */
    private static function sector(array $variants): ?int
    {
        foreach ($variants as $variant) {
            if ($variant->currentVersion?->commodity_sector_id !== null) {
                return $variant->currentVersion->commodity_sector_id;
            }
        }

        return $variants[0]->client?->commodity_sector_id;
    }

    private static function local(Carbon $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::TIMEZONE);
    }

    /**
     * @param  array<array-key, string|null>  $amounts
     */
    private static function max(array $amounts): ?string
    {
        $max = null;

        foreach ($amounts as $amount) {
            if ($amount !== null && ($max === null || BigDecimal::of($amount)->isGreaterThan($max))) {
                $max = $amount;
            }
        }

        return $max;
    }
}
