<?php

namespace App\Domain\Reports\Services;

use App\Domain\Reports\Data\AgentReportRow;
use App\Domain\Reports\Data\GroupFact;
use App\Domain\Reports\Data\ProposalsSummary;
use App\Enums\ProposalStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Figures of the reports on the proposals (M10 §5; D-522) from the GroupFact of ProposalFacts, with
 * exact decimal arithmetic (C5):
 *
 * - sold: approved groups with the client's choice made (or one variant), at the final total of the
 *   current frozen version; never the "not chosen" variants; cancelled groups out (RB-R3);
 * - average discount = (list − final) / list on the sums of the sold groups;
 * - approval rate = approved / (approved + rejected), by group; a group waiting for the client's
 *   choice is approved.
 */
final class ProposalReports
{
    /** Statuses of a group, in the order of the reports. */
    public const STATUSES = [ProposalStatus::Draft, ProposalStatus::Submitted, ProposalStatus::Approved, ProposalStatus::Rejected, ProposalStatus::Cancelled];

    /**
     * R-01.
     *
     * @param  list<GroupFact>  $facts
     */
    public function summary(array $facts): ProposalsSummary
    {
        $counts = array_fill_keys(array_map(fn (ProposalStatus $status): string => $status->value, self::STATUSES), 0);
        $soldList = BigDecimal::zero();
        $soldFinal = BigDecimal::zero();
        $awaitingMax = BigDecimal::zero();
        $cancelledFinal = BigDecimal::zero();
        $sold = 0;
        $awaiting = 0;

        foreach ($facts as $fact) {
            $counts[$fact->status->value] = ($counts[$fact->status->value] ?? 0) + 1;

            if ($fact->isSold()) {
                $sold++;
                $soldList = $soldList->plus($fact->soldList ?? '0');
                $soldFinal = $soldFinal->plus($fact->soldFinal ?? '0');
            }

            if ($fact->awaitingChoice) {
                $awaiting++;
                $awaitingMax = $awaitingMax->plus($fact->maxFinal ?? '0');
            }

            if ($fact->cancelledFinal !== null) {
                $cancelledFinal = $cancelledFinal->plus($fact->cancelledFinal);
            }
        }

        return new ProposalsSummary(
            total: count($facts),
            counts: $counts,
            soldCount: $sold,
            soldList: self::money($soldList),
            soldFinal: self::money($soldFinal),
            averageDiscount: $soldList->isZero() ? null : self::percent($soldList->minus($soldFinal), $soldList),
            awaitingChoiceCount: $awaiting,
            awaitingChoiceMax: self::money($awaitingMax),
            approvalRate: self::rate($counts[ProposalStatus::Approved->value], $counts[ProposalStatus::Rejected->value]),
            cancelledCount: $counts[ProposalStatus::Cancelled->value],
            cancelledFinal: self::money($cancelledFinal),
        );
    }

    /**
     * R-02: one row per agent with at least one group, plus the agents passed in $agentIds (active
     * agents without proposals), the highest sold value first.
     *
     * @param  list<GroupFact>  $facts
     * @param  list<int>  $agentIds
     * @return list<AgentReportRow>
     */
    public function byAgent(array $facts, array $agentIds = []): array
    {
        $byAgent = array_fill_keys($agentIds, []);

        foreach ($facts as $fact) {
            $byAgent[$fact->agentId][] = $fact;
        }

        $rows = [];

        foreach ($byAgent as $agentId => $agentFacts) {
            $summary = $this->summary($agentFacts);
            $rows[] = new AgentReportRow(
                agentId: $agentId,
                total: $summary->total,
                drafts: $summary->counts[ProposalStatus::Draft->value],
                submitted: $summary->counts[ProposalStatus::Submitted->value],
                approved: $summary->counts[ProposalStatus::Approved->value],
                rejected: $summary->counts[ProposalStatus::Rejected->value],
                cancelled: $summary->cancelledCount,
                soldFinal: $summary->soldFinal,
                approvalRate: $summary->approvalRate,
            );
        }

        usort($rows, fn (AgentReportRow $a, AgentReportRow $b): int => BigDecimal::of($b->soldFinal)->compareTo($a->soldFinal) ?: $b->total <=> $a->total ?: $a->agentId <=> $b->agentId);

        return $rows;
    }

    private static function money(BigDecimal $amount): string
    {
        return (string) $amount->toScale(2, RoundingMode::HalfUp);
    }

    private static function percent(BigDecimal $part, BigDecimal $whole): string
    {
        return (string) $part->multipliedBy(100)->dividedBy($whole, 1, RoundingMode::HalfUp);
    }

    private static function rate(int $approved, int $rejected): ?string
    {
        $decided = $approved + $rejected;

        return $decided === 0 ? null : self::percent(BigDecimal::of($approved), BigDecimal::of($decided));
    }
}
