<?php

namespace App\Domain\Reports\Data;

use App\Enums\ProposalStatus;
use Carbon\CarbonImmutable;

/**
 * One proposal (group of variants, D-396) as the reports count it (D-522).
 *
 * - soldList, soldFinal: list and final total of the approved variant chosen (or the only one),
 *   from its current frozen version (RB-R2, D-041, D-096); null when the group is not sold.
 * - awaitingChoice: approved with two or more variants still approved, the client has not chosen
 *   (D-410): not in the sold value, maxFinal is the highest final total of its variants.
 * - cancelledFinal: final total of the cancelled variant (RB-R3), shown only with the filter.
 * - soldVersionId: the current frozen version of the sold variant, whose club rows R-03 reads.
 * - sectorId: commodity sector of the client, frozen on the version at the approval (R-05); for
 *   the groups never approved, the sector the client has now.
 */
final readonly class GroupFact
{
    public function __construct(
        public int $groupId,
        public int $number,
        public int $agentId,
        public ProposalStatus $status,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $approvedAt,
        public ?string $soldList,
        public ?string $soldFinal,
        public bool $awaitingChoice,
        public ?string $maxFinal,
        public ?string $cancelledFinal,
        public ?int $clientId,
        public ?int $soldVersionId = null,
        public ?int $sectorId = null,
    ) {}

    public function isSold(): bool
    {
        return $this->soldFinal !== null;
    }
}
