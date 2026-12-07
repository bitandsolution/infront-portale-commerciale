<?php

namespace App\Domain\Reports\Services;

use App\Domain\Catalog\Services\PriceListGrid;
use App\Domain\Inventory\Services\InventoryAvailability;
use App\Domain\Reports\Data\ClubOccupation;
use App\Models\Club;
use App\Models\InventoryCommitment;
use App\Models\Proposal;
use App\Models\Season;

/**
 * R-04 "Occupazione magazzino" (M10 §5; D-523): every Infront club enrolled in the season (the
 * clubs of the capacity page) with the availability of its resources, from the only
 * implementation of the residuals (InventoryAvailability, seasonal method: another method is
 * refused there, D-293), and the proposals with forced open commitments on it.
 */
final class InventoryOccupation
{
    public function __construct(
        private readonly PriceListGrid $grid,
        private readonly InventoryAvailability $availability,
    ) {}

    /**
     * @return list<ClubOccupation>
     */
    public function forSeason(Season $season): array
    {
        $this->availability->ensureSeasonal();
        $forced = $this->forcedProposals($season);

        return array_values($this->grid->clubs($season)->map(fn (Club $club): ClubOccupation => new ClubOccupation(
            club: $club,
            resources: $this->availability->forClub($season, $club),
            forced: $forced[$club->id] ?? [],
        ))->all());
    }

    /**
     * Proposals with open forced commitments, by club, by number.
     *
     * @return array<int, list<Proposal>>
     */
    private function forcedProposals(Season $season): array
    {
        $pairs = InventoryCommitment::query()
            ->where('season_id', $season->id)
            ->whereNull('released_at')
            ->where('is_forced', true)
            ->distinct()
            ->get(['club_id', 'proposal_id']);
        $proposals = Proposal::query()->whereIn('id', $pairs->pluck('proposal_id')->unique()->all())->orderBy('number')->get()->keyBy('id');
        $result = [];

        foreach ($proposals as $proposal) {
            foreach ($pairs as $pair) {
                if ($pair->proposal_id === $proposal->id) {
                    $result[$pair->club_id][] = $proposal;
                }
            }
        }

        return $result;
    }
}
