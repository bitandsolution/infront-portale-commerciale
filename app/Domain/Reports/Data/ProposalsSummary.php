<?php

namespace App\Domain\Reports\Data;

/**
 * R-01 Dashboard proposte (M10 §5, D-522): groups per status; sold value (approved with the client's
 * choice made, list and final total, average discount); approved groups still waiting for the
 * choice of the client; approval rate; cancelled groups when asked for (RB-R3). Amounts are exact
 * decimal strings, percentages strings with one decimal, null when there is nothing to divide.
 */
final readonly class ProposalsSummary
{
    /**
     * @param  array<string, int>  $counts  groups by status value (draft, submitted, approved, rejected, cancelled)
     */
    public function __construct(
        public int $total,
        public array $counts,
        public int $soldCount,
        public string $soldList,
        public string $soldFinal,
        public ?string $averageDiscount,
        public int $awaitingChoiceCount,
        public string $awaitingChoiceMax,
        public ?string $approvalRate,
        public int $cancelledCount,
        public string $cancelledFinal,
    ) {}
}
