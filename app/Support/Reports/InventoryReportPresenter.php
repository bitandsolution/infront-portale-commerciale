<?php

namespace App\Support\Reports;

use App\Domain\Inventory\Data\ResourceAvailability;
use App\Domain\Inventory\Services\InventoryAvailability;
use App\Domain\Reports\Data\ClubOccupation;
use App\Domain\Reports\Services\InventoryOccupation;
use App\Enums\InventoryResource;
use App\Models\Proposal;
use App\Models\Season;
use App\Support\Inventory\InventoryPresenter;

/**
 * Data of "Report › Occupazione magazzino" (R-04; D-523): one table per kind of resource (LED pools
 * in m′ss″ per match, partnership contracts by tier, hospitality seats by variant), a row per club
 * and a cell per value with residual, committed and capacity, formatted by the server; the
 * residuals below zero are marked, "oltre la capacità" when forced commitments caused them. Each
 * club lists its forced proposals with the link to the group; the total row sums the managed
 * resources.
 */
final class InventoryReportPresenter
{
    public function __construct(
        private readonly InventoryOccupation $occupation,
        private readonly InventoryAvailability $availability,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function page(Season $season): array
    {
        $clubs = $this->occupation->forSeason($season);

        return [
            'groups' => array_map(function (InventoryResource $resource) use ($clubs): array {
                $columns = $this->availability->values($resource);
                $totals = [];

                foreach ($clubs as $club) {
                    foreach ($club->resources[$resource->value] as $item) {
                        if ($item->isConfigured && $item->isEnabled) {
                            $total = $totals[$item->valueId] ?? ['capacity' => 0, 'committed' => 0];
                            $totals[$item->valueId] = ['capacity' => $total['capacity'] + $item->capacity, 'committed' => $total['committed'] + $item->committed];
                        }
                    }
                }

                return [
                    'resource' => $resource->value,
                    'columns' => array_values($columns->map(fn ($value): array => ['id' => $value->id, 'name' => $value->name])->all()),
                    'totals' => array_values($columns->map(fn ($value): ?array => isset($totals[$value->id]) ? [
                        'remaining' => InventoryPresenter::signedQuantity($resource, $totals[$value->id]['capacity'] - $totals[$value->id]['committed']),
                        'committed' => InventoryPresenter::quantity($resource, $totals[$value->id]['committed']),
                        'capacity' => InventoryPresenter::quantity($resource, $totals[$value->id]['capacity']),
                        'negative' => $totals[$value->id]['committed'] > $totals[$value->id]['capacity'],
                    ] : null)->all()),
                ];
            }, InventoryResource::cases()),
            'rows' => array_map(fn (ClubOccupation $club): array => [
                'id' => $club->club->id,
                'name' => $club->club->name,
                'cells' => array_map(
                    fn (array $items): array => array_map(self::cell(...), $items),
                    $club->resources,
                ),
                'forced' => array_map(fn (Proposal $proposal): array => [
                    'number' => $proposal->number,
                    'url' => route('proposals.groups.show', (int) $proposal->proposal_group_id),
                ], $club->forced),
            ], $clubs),
        ];
    }

    /**
     * @return array{state: string, remaining: string|null, committed: string|null, capacity: string|null, negative: bool, overCapacity: bool}
     */
    private static function cell(ResourceAvailability $item): array
    {
        $managed = $item->isConfigured && $item->isEnabled;

        return [
            'state' => ! $item->isConfigured ? 'not_configured' : ($item->isEnabled ? 'managed' : 'not_managed'),
            'remaining' => $managed ? InventoryPresenter::signedQuantity($item->resource, $item->remaining()) : null,
            'committed' => $managed || $item->committed > 0 ? InventoryPresenter::quantity($item->resource, $item->committed) : null,
            'capacity' => $managed ? InventoryPresenter::quantity($item->resource, $item->capacity) : null,
            'negative' => $managed && $item->remaining() < 0,
            'overCapacity' => $managed && $item->isOverCapacity(),
        ];
    }
}
