<?php

namespace App\Domain\Reports\Data;

/**
 * One commodity sector of R-05 "Clienti per settore" (M10 §5; D-522): clients and proposals of the
 * season in the sector, approved groups (also those waiting for the client's choice) and sold
 * value at the final total; share is the percentage of the sold value of the report (1 decimal),
 * null when nothing is sold.
 */
final readonly class SectorReportRow
{
    public function __construct(
        public ?int $sectorId,
        public int $clients,
        public int $proposals,
        public int $approved,
        public int $sold,
        public string $soldFinal,
        public ?string $share,
    ) {}
}
