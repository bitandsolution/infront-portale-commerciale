<?php

namespace App\Support\Reports;

use App\Domain\Reports\Data\ClubReportRow;
use App\Domain\Reports\Data\ReportFilters;
use App\Domain\Reports\Data\SectorReportRow;
use App\Domain\Reports\Services\ProposalFacts;
use App\Domain\Reports\Services\SalesReports;
use App\Models\Club;
use App\Models\CommoditySector;
use App\Models\HospitalityVariant;
use App\Models\PartnershipTier;
use App\Support\Amounts;
use App\Support\LedDuration;
use App\Support\Text;
use Brick\Math\BigDecimal;

/**
 * Data of the pages "Report › Proposte per club" (R-03) and "Report › Clienti per settore" (R-05).
 * Amounts in Italian notation, LED as "28′30″"; nothing is computed in the browser.
 */
final class SalesReportsPresenter
{
    public function __construct(
        private readonly ProposalFacts $facts,
        private readonly SalesReports $reports,
    ) {}

    /**
     * Columns of partnership tiers and hospitality variants: the active ones of the catalogue,
     * plus any inactive one that was sold; a total row.
     *
     * @return array<string, mixed>
     */
    public function clubs(ReportFilters $filters): array
    {
        $rows = $this->reports->byClub($this->facts->for($filters), $filters->clubId);
        $tierIds = [];
        $variantIds = [];

        foreach ($rows as $row) {
            $tierIds = [...$tierIds, ...array_keys($row->tiers)];
            $variantIds = [...$variantIds, ...array_keys($row->seats)];
        }

        $tiers = PartnershipTier::query()->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $tierIds))
            ->orderBy('sort_order')->orderBy('name')->get();
        $variants = HospitalityVariant::query()->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $variantIds))
            ->orderBy('sort_order')->orderBy('name')->get();
        $clubs = Club::query()->whereIn('id', array_map(fn (ClubReportRow $row): int => $row->clubId, $rows))->get()->keyBy('id');

        $total = BigDecimal::zero();
        $led = 0;
        $tierTotals = [];
        $seatTotals = [];

        foreach ($rows as $row) {
            $total = $total->plus($row->value);
            $led += $row->ledSeconds;

            foreach ($row->tiers as $id => $count) {
                $tierTotals[$id] = ($tierTotals[$id] ?? 0) + $count;
            }

            foreach ($row->seats as $id => $count) {
                $seatTotals[$id] = ($seatTotals[$id] ?? 0) + $count;
            }
        }

        return [
            'tiers' => array_values($tiers->map(fn (PartnershipTier $tier): array => ['id' => $tier->id, 'name' => $tier->name])->all()),
            'variants' => array_values($variants->map(fn (HospitalityVariant $variant): array => ['id' => $variant->id, 'name' => $variant->name])->all()),
            'rows' => array_map(function (ClubReportRow $row) use ($clubs, $tiers, $variants, $filters): array {
                $club = $clubs->get($row->clubId);

                return [
                    'id' => $row->clubId,
                    'name' => $club instanceof Club ? $club->name : '—',
                    'proposals' => $row->proposals,
                    'value' => Amounts::italian($row->value),
                    'led' => $row->ledSeconds > 0 ? LedDuration::format($row->ledSeconds) : null,
                    'tiers' => array_values($tiers->map(fn (PartnershipTier $tier): int => $row->tiers[$tier->id] ?? 0)->all()),
                    'seats' => array_values($variants->map(fn (HospitalityVariant $variant): int => $row->seats[$variant->id] ?? 0)->all()),
                    'url' => route('pages.reports_proposals', ['club' => $row->clubId, 'data' => $filters->dateBasis->value]),
                ];
            }, $rows),
            'total' => $rows === [] ? null : [
                'value' => Amounts::italian((string) $total->toScale(2)),
                'led' => $led > 0 ? LedDuration::format($led) : null,
                'tiers' => array_values($tiers->map(fn (PartnershipTier $tier): int => $tierTotals[$tier->id] ?? 0)->all()),
                'seats' => array_values($variants->map(fn (HospitalityVariant $variant): int => $seatTotals[$variant->id] ?? 0)->all()),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sectors(ReportFilters $filters): array
    {
        $rows = $this->reports->bySector($this->facts->for($filters));
        $sectors = CommoditySector::query()->whereIn('id', array_filter(array_map(fn (SectorReportRow $row): ?int => $row->sectorId, $rows)))->get()->keyBy('id');

        return array_map(function (SectorReportRow $row) use ($sectors): array {
            $sector = $row->sectorId !== null ? $sectors->get($row->sectorId) : null;

            return [
                'id' => $row->sectorId,
                'name' => $sector instanceof CommoditySector ? $sector->name : Text::get('ui.reports.sectors.no_sector'),
                'active' => ! $sector instanceof CommoditySector || $sector->is_active,
                'clients' => $row->clients,
                'proposals' => $row->proposals,
                'approved' => $row->approved,
                'sold' => $row->sold,
                'soldFinal' => Amounts::italian($row->soldFinal),
                'share' => $row->share === null ? null : str_replace('.', ',', $row->share),
            ];
        }, $rows);
    }
}
