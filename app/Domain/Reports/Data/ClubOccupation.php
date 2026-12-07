<?php

namespace App\Domain\Reports\Data;

use App\Domain\Inventory\Data\ResourceAvailability;
use App\Models\Club;
use App\Models\Proposal;

/**
 * One club of R-04 "Occupazione magazzino" (M10 §5; D-523): capacity, committed and residual of
 * every resource from InventoryAvailability (seasonal method), and the proposals whose open
 * commitments on the club are forced (D-070).
 */
final readonly class ClubOccupation
{
    /**
     * @param  array{pool: list<ResourceAvailability>, partnership: list<ResourceAvailability>, hospitality: list<ResourceAvailability>}  $resources
     * @param  list<Proposal>  $forced
     */
    public function __construct(
        public Club $club,
        public array $resources,
        public array $forced,
    ) {}
}
