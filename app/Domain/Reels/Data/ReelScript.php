<?php

namespace App\Domain\Reels\Data;

use App\Domain\Documents\Data\LayoutPage;

/**
 * What the reel of an approved proposal shows, read from its frozen version and never recalculated:
 * client, number and season, the clubs, the network sums of the KPI, the campaign KPI and the total.
 */
final readonly class ReelScript
{
    /**
     * @param  list<ReelClub>  $clubs
     * @param  array<string, int>  $network  KPI code → network sum (FANBASE_ITALY, HOME_AUDIENCE, ANNUAL_ATTENDANCE)
     * @param  array<string, array{club: string, page: LayoutPage}>  $ledMockups  format code → LED simulation of the logo of the client on the first club with that format
     */
    public function __construct(
        public int $groupId,
        public int $versionId,
        public int $number,
        public ?string $letter,
        public string $clientName,
        public ?string $clientLogoPath,
        public string $seasonName,
        public array $clubs,
        public array $network,
        public int $months,
        public int $matches,
        public int $spots,
        public ?int $topMatches,
        public string $finalTotal,
        public array $ledMockups = [],
    ) {}

    /**
     * The LED formats sold, in the order of the clubs, each with its clubs: one visibility scene each.
     *
     * @return array<string, array{name: string, clubs: list<ReelClub>}>
     */
    public function formats(): array
    {
        $formats = [];

        foreach ($this->clubs as $club) {
            if ($club->formatCode === null || $club->ledSeconds === 0) {
                continue;
            }

            $formats[$club->formatCode] ??= ['name' => (string) $club->formatName, 'clubs' => []];
            $formats[$club->formatCode]['clubs'][] = $club;
        }

        return $formats;
    }
}
