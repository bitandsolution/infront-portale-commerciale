<?php

namespace App\Domain\Reports\Services;

use App\Domain\Catalog\Services\PriceListGrid;
use App\Domain\Content\Data\CompletenessRow;
use App\Domain\Content\Services\ContentCompleteness;
use App\Domain\Inventory\Exceptions\InventoryActionNotAllowed;
use App\Domain\Inventory\Services\InventoryAvailability;
use App\Domain\Reports\Data\DashboardAlert;
use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\ProposalGroup;
use App\Models\Season;

/**
 * Warnings of the dashboard of admin and manager on the season of the top bar (D-526), only those
 * with something to count, in this order:
 *
 * - negative residuals: managed resources of the clubs of the season with committed above
 *   capacity (InventoryAvailability; nothing with a method other than the seasonal one, D-293);
 * - KPI missing and KPI not updated for 6 months: clubs of the completeness check (D-507);
 * - cover, recap or closing missing: rows of the completeness check, the network included (D-489);
 * - documents not generated: current documents of the groups of the season in "Non riuscito".
 */
final class DashboardAlerts
{
    public function __construct(
        private readonly PriceListGrid $grid,
        private readonly InventoryAvailability $availability,
        private readonly ContentCompleteness $completeness,
    ) {}

    /**
     * @return list<DashboardAlert>
     */
    public function forSeason(Season $season): array
    {
        $completeness = $this->completeness->forSeason($season);
        $rows = [...$completeness->clubs, $completeness->network];
        $clubs = $completeness->clubs;
        $failed = Document::query()
            ->whereNull('superseded_at')
            ->where('status', DocumentStatus::Failed->value)
            ->whereIn('proposal_group_id', ProposalGroup::query()->where('season_id', $season->id)->select('id'))
            ->pluck('proposal_group_id')
            ->unique()
            ->values();

        $alerts = [
            new DashboardAlert(DashboardAlert::NEGATIVE_RESIDUALS, $this->negativeResiduals($season)),
            new DashboardAlert(DashboardAlert::MISSING_KPIS, count(array_filter($clubs, fn (CompletenessRow $row): bool => $row->missingKpis !== []))),
            new DashboardAlert(DashboardAlert::STALE_KPIS, count(array_filter($clubs, fn (CompletenessRow $row): bool => $row->staleKpis !== []))),
            new DashboardAlert(DashboardAlert::MISSING_SLIDES, count(array_filter($rows, fn (CompletenessRow $row): bool => $row->missingSlides !== []))),
            new DashboardAlert(DashboardAlert::FAILED_DOCUMENTS, $failed->count(), $failed->count() === 1 ? (int) $failed->first() : null),
        ];

        return array_values(array_filter($alerts, fn (DashboardAlert $alert): bool => $alert->count > 0));
    }

    private function negativeResiduals(Season $season): int
    {
        try {
            $this->availability->ensureSeasonal();
        } catch (InventoryActionNotAllowed) {
            return 0;
        }

        $count = 0;

        foreach ($this->grid->clubs($season) as $club) {
            foreach ($this->availability->forClub($season, $club) as $items) {
                foreach ($items as $item) {
                    $count += $item->isConfigured && $item->isEnabled && $item->remaining() < 0 ? 1 : 0;
                }
            }
        }

        return $count;
    }
}
