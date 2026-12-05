<?php

namespace App\Domain\Content\Data;

/**
 * The completeness check of the contents of a season (M08 F-09; D-489, D-504…D-508; F6-04): one row per
 * sellable club, by name, then the row of the network document. Without a price list of the season
 * ($hasPriceList false) every active Infront club enrolled in the season is listed, with only KPI and
 * mandatory slides checked (D-504).
 */
final readonly class SeasonCompleteness
{
    /**
     * @param  list<CompletenessRow>  $clubs
     */
    public function __construct(
        public bool $hasPriceList,
        public array $clubs,
        public CompletenessRow $network,
    ) {}

    public function completeClubs(): int
    {
        return count(array_filter($this->clubs, fn (CompletenessRow $row): bool => $row->isComplete()));
    }
}
