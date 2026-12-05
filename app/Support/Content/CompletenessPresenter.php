<?php

namespace App\Support\Content;

use App\Domain\Content\Data\CompletenessRow;
use App\Domain\Content\Data\SeasonCompleteness;
use App\Support\Text;

/**
 * Props of the panel "Completezza" of the slide library (M08 F-09; D-489, D-504…D-508; F6-04): one row
 * per sellable club, then the network document, with what is missing and the link to the KPI of the
 * club.
 */
final class CompletenessPresenter
{
    /**
     * @return array{hasPriceList: bool, complete: int, total: int, rows: list<array<string, mixed>>}
     */
    public static function panel(SeasonCompleteness $completeness): array
    {
        return [
            'hasPriceList' => $completeness->hasPriceList,
            'complete' => $completeness->completeClubs(),
            'total' => count($completeness->clubs),
            'rows' => array_map(self::row(...), [...$completeness->clubs, $completeness->network]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(CompletenessRow $row): array
    {
        return [
            'key' => $row->club !== null ? 'club-'.$row->club->id : 'network',
            'name' => $row->club !== null ? $row->club->name : Text::get('ui.content.completeness.network'),
            'isNetwork' => $row->isNetwork(),
            'complete' => $row->isComplete(),
            'kpiTotal' => $row->kpiTotal,
            'missingKpis' => $row->missingKpis,
            'staleKpis' => $row->staleKpis,
            'missingSlides' => array_map(
                fn (string $slide): string => Text::get('ui.content.completeness.slides.'.$slide),
                $row->missingSlides,
            ),
            'uncoveredTiers' => $row->uncoveredTiers,
            'uncoveredFormats' => $row->uncoveredFormats,
            'kpiUrl' => $row->club !== null ? route('content.kpis.edit', $row->club) : null,
        ];
    }
}
