<?php

namespace App\Domain\Reports\Data;

/**
 * One club of R-03 "Proposte per club" (M10 §5; D-522): what the sold proposals of the season hold
 * for the club, from the club rows of their current frozen versions (RB-R2).
 *
 * - value: sum of the club totals at list price (D-103: the discount is on the total of the
 *   proposal, never on a club row).
 * - ledSeconds: LED seconds per match sold, the quantity the inventory commits (D-051).
 * - tiers: partnership contracts by tier id (the Libera package included, D-052).
 * - seats: hospitality seats by variant id.
 */
final readonly class ClubReportRow
{
    /**
     * @param  array<int, int>  $tiers
     * @param  array<int, int>  $seats
     */
    public function __construct(
        public int $clubId,
        public int $proposals,
        public string $value,
        public int $ledSeconds,
        public array $tiers,
        public array $seats,
    ) {}
}
