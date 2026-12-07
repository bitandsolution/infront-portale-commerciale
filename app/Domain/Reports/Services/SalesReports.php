<?php

namespace App\Domain\Reports\Services;

use App\Domain\Reports\Data\ClubReportRow;
use App\Domain\Reports\Data\GroupFact;
use App\Domain\Reports\Data\SectorReportRow;
use App\Enums\ProposalStatus;
use App\Models\ProposalVersionClub;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * R-03 "Proposte per club" and R-05 "Clienti per settore" (M10 §5; D-130, D-522), from the facts
 * of ProposalFacts.
 *
 * R-03 counts only the sold proposals (approved, client's choice made): for each club of the
 * current frozen version of the sold variant its value at list price, LED seconds per match,
 * partnership contract and hospitality seats. With the club filter only that club is listed.
 *
 * R-05 groups every proposal of the report by the commodity sector of its client.
 */
final class SalesReports
{
    /**
     * @param  list<GroupFact>  $facts
     * @return list<ClubReportRow>
     */
    public function byClub(array $facts, ?int $clubId = null): array
    {
        $versionIds = array_values(array_filter(array_map(fn (GroupFact $fact): ?int => $fact->soldVersionId, $facts)));

        if ($versionIds === []) {
            return [];
        }

        $rows = ProposalVersionClub::query()
            ->whereIn('proposal_version_id', $versionIds)
            ->when($clubId !== null, fn ($query) => $query->where('club_id', $clubId))
            ->with('seats')
            ->get();

        /** @var array<int, array{proposals: array<int, true>, value: BigDecimal, led: int, tiers: array<int, int>, seats: array<int, int>}> $clubs */
        $clubs = [];

        foreach ($rows as $row) {
            $club = $clubs[$row->club_id] ?? ['proposals' => [], 'value' => BigDecimal::zero(), 'led' => 0, 'tiers' => [], 'seats' => []];
            $club['proposals'][$row->proposal_version_id] = true;
            $club['value'] = $club['value']->plus($row->club_total ?? '0');
            $club['led'] += $row->led_format_id !== null ? (int) $row->led_seconds_per_match : 0;

            if ($row->partnership_tier_id !== null) {
                $club['tiers'][$row->partnership_tier_id] = ($club['tiers'][$row->partnership_tier_id] ?? 0) + 1;
            }

            foreach ($row->seats as $seat) {
                $club['seats'][$seat->hospitality_variant_id] = ($club['seats'][$seat->hospitality_variant_id] ?? 0) + $seat->seats;
            }

            $clubs[$row->club_id] = $club;
        }

        $result = [];

        foreach ($clubs as $id => $club) {
            $result[] = new ClubReportRow(
                clubId: $id,
                proposals: count($club['proposals']),
                value: (string) $club['value']->toScale(2),
                ledSeconds: $club['led'],
                tiers: $club['tiers'],
                seats: $club['seats'],
            );
        }

        usort($result, fn (ClubReportRow $a, ClubReportRow $b): int => BigDecimal::of($b->value)->compareTo($a->value) ?: $a->clubId <=> $b->clubId);

        return $result;
    }

    /**
     * @param  list<GroupFact>  $facts
     * @return list<SectorReportRow>
     */
    public function bySector(array $facts): array
    {
        /** @var array<string, array{sector: int|null, clients: array<int, true>, proposals: int, approved: int, sold: int, final: BigDecimal}> $sectors */
        $sectors = [];
        $total = BigDecimal::zero();

        foreach ($facts as $fact) {
            $key = (string) ($fact->sectorId ?? 0);
            $sector = $sectors[$key] ?? ['sector' => $fact->sectorId, 'clients' => [], 'proposals' => 0, 'approved' => 0, 'sold' => 0, 'final' => BigDecimal::zero()];

            if ($fact->clientId !== null) {
                $sector['clients'][$fact->clientId] = true;
            }

            $sector['proposals']++;
            $sector['approved'] += $fact->status === ProposalStatus::Approved ? 1 : 0;

            if ($fact->isSold()) {
                $sector['sold']++;
                $sector['final'] = $sector['final']->plus((string) $fact->soldFinal);
                $total = $total->plus((string) $fact->soldFinal);
            }

            $sectors[$key] = $sector;
        }

        $rows = array_map(fn (array $sector): SectorReportRow => new SectorReportRow(
            sectorId: $sector['sector'],
            clients: count($sector['clients']),
            proposals: $sector['proposals'],
            approved: $sector['approved'],
            sold: $sector['sold'],
            soldFinal: (string) $sector['final']->toScale(2),
            share: $total->isZero() ? null : (string) $sector['final']->multipliedBy(100)->dividedBy($total, 1, RoundingMode::HalfUp),
        ), array_values($sectors));

        usort($rows, fn (SectorReportRow $a, SectorReportRow $b): int => BigDecimal::of($b->soldFinal)->compareTo($a->soldFinal) ?: $b->proposals <=> $a->proposals ?: ($a->sectorId ?? PHP_INT_MAX) <=> ($b->sectorId ?? PHP_INT_MAX));

        return $rows;
    }
}
