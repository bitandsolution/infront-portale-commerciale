<?php

namespace App\Domain\Content\Data;

use App\Models\Club;

/**
 * One row of the completeness check of a season (M08 F-09; D-489, D-504…D-508; F6-04): a sellable club
 * (its club document) or the network document (Infront slides, $club null). It lists the active KPI
 * without a value and those not updated for more than 6 months (clubs only, D-507), the mandatory
 * slides missing from its library (cover, recap, closing: D-405, D-489) and the tiers (not the Libera)
 * and formats with a price in the list without a slide that covers them (D-505, D-506). The warnings
 * never block: the document is generated anyway (M08 §10).
 */
final readonly class CompletenessRow
{
    public const COVER = 'cover';

    public const RECAP = 'recap';

    public const CLOSING = 'closing';

    /**
     * @param  list<string>  $missingKpis  names of the active KPI without a value, in the order of the definitions
     * @param  list<string>  $staleKpis  names of the KPI not updated for more than 6 months
     * @param  list<self::COVER|self::RECAP|self::CLOSING>  $missingSlides
     * @param  list<string>  $uncoveredTiers  names, in the order of the catalogue
     * @param  list<string>  $uncoveredFormats  names, in the order of the catalogue
     */
    public function __construct(
        public ?Club $club,
        public int $kpiTotal,
        public array $missingKpis,
        public array $staleKpis,
        public array $missingSlides,
        public array $uncoveredTiers,
        public array $uncoveredFormats,
    ) {}

    public function isNetwork(): bool
    {
        return $this->club === null;
    }

    public function isComplete(): bool
    {
        return $this->missingKpis === []
            && $this->staleKpis === []
            && $this->missingSlides === []
            && $this->uncoveredTiers === []
            && $this->uncoveredFormats === [];
    }
}
