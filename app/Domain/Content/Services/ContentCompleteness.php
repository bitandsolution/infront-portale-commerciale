<?php

namespace App\Domain\Content\Services;

use App\Domain\Catalog\Services\PriceListGrid;
use App\Domain\Content\Data\ClubKpiFigures;
use App\Domain\Content\Data\CompletenessRow;
use App\Domain\Content\Data\SeasonCompleteness;
use App\Enums\DocumentLayout;
use App\Enums\DocumentType;
use App\Enums\SlideConditionType;
use App\Enums\SlideDocumentType;
use App\Enums\SlideScope;
use App\Models\Club;
use App\Models\ClubKpiValue;
use App\Models\KpiDefinition;
use App\Models\LedFormat;
use App\Models\LedPrice;
use App\Models\PartnershipPrice;
use App\Models\PartnershipTier;
use App\Models\HospitalityPrice;
use App\Models\PriceList;
use App\Models\Season;
use App\Models\Slide;
use App\Models\SlideSection;
use Illuminate\Support\Carbon;

/**
 * Completeness check of the contents of a season (M08 F-09, §10; D-489, D-504…D-508; F6-04): the only
 * implementation, used by the panel "Completezza" of the slide library.
 *
 * - Clubs (D-504): the active Infront clubs enrolled in the season (PriceListGrid) with at least one
 *   price in the price list of the season, published or draft; without a price list every one of them,
 *   with only KPI and mandatory slides checked.
 * - KPI (D-507): for every club the active KPI without a value (ClubKpis) and those not updated for more
 *   than 6 months (ClubKpiValue::STALE_MONTHS, D-492); none for the network.
 * - Mandatory slides (D-405, D-489): an active cover, recap (club or network) and closing slide in the
 *   library of the document: the slides of the club of type club or both, or the Infront slides of
 *   type network or both.
 * - Tiers and formats (D-505, D-506): those with a price in the list, a column of the grid (active, not
 *   the Libera), whatever their availability, without an active slide of that library with the explicit
 *   condition on them (SlideCoverage); for the network the union over the sellable clubs.
 */
final class ContentCompleteness
{
    public function __construct(
        private readonly PriceListGrid $grid,
        private readonly ClubKpis $kpis,
    ) {}

    public function forSeason(Season $season, ?Carbon $now = null): SeasonCompleteness
    {
        $now ??= Carbon::now();
        $priceList = PriceList::query()->where('season_id', $season->id)->first();

        /** @var array<int, list<string>> $tierCodes club id → tier codes with a price */
        $tierCodes = [];
        /** @var array<int, list<string>> $formatCodes club id → format codes with a price */
        $formatCodes = [];
        $clubs = $this->grid->clubs($season);

        if ($priceList !== null) {
            $tierCodes = $this->codesByClub($priceList->partnershipPrices()
                ->whereIn('partnership_tier_id', $this->grid->partnershipTiers()->modelKeys())
                ->get(['club_id', 'partnership_tier_id'])
                ->map(fn (PartnershipPrice $price): array => [$price->club_id, $price->partnership_tier_id])
                ->all(), $this->grid->partnershipTiers()->pluck('code', 'id')->all());
            $formatCodes = $this->codesByClub($priceList->ledPrices()
                ->whereIn('led_format_id', $this->grid->ledFormats()->modelKeys())
                ->get(['club_id', 'led_format_id'])
                ->map(fn (LedPrice $price): array => [$price->club_id, $price->led_format_id])
                ->all(), $this->grid->ledFormats()->pluck('code', 'id')->all());

            $priced = [
                ...array_keys($tierCodes),
                ...array_keys($formatCodes),
                ...$priceList->hospitalityPrices()->get(['club_id'])->map(fn (HospitalityPrice $price): int => $price->club_id)->all(),
            ];
            $clubs = $clubs->filter(fn (Club $club): bool => in_array($club->id, $priced, true))->values();
        }

        $slides = Slide::query()
            ->with(['conditions', 'section'])
            ->where('season_id', $season->id)
            ->where('language', Slide::LANGUAGE)
            ->where('is_active', true)
            ->get();

        $kpiSet = $this->kpis->of($season, array_fill_keys($clubs->modelKeys(), null));
        $definitions = KpiDefinition::query()->activeOrdered()->get();
        $stale = $this->staleKpis($season, $clubs->modelKeys(), $definitions->all(), $now);

        $rows = [];

        foreach ($clubs as $club) {
            $library = $slides->filter(fn (Slide $slide): bool => $slide->scope === SlideScope::Club
                && $slide->club_id === $club->id
                && $slide->document_type->fits(DocumentType::Club));
            $figures = $kpiSet->clubs[$club->id] ?? new ClubKpiFigures($club->id, $club->name, null, []);

            $rows[] = new CompletenessRow(
                club: $club,
                kpiTotal: $definitions->count(),
                missingKpis: array_values($definitions
                    ->filter(fn (KpiDefinition $definition): bool => ! $figures->has($definition->code))
                    ->pluck('name')
                    ->all()),
                staleKpis: $stale[$club->id] ?? [],
                missingSlides: $this->missingSlides($library, DocumentType::Club),
                uncoveredTiers: $this->names(PartnershipTier::class, SlideCoverage::uncovered($library, SlideConditionType::PartnershipTier, $tierCodes[$club->id] ?? [])),
                uncoveredFormats: $this->names(LedFormat::class, SlideCoverage::uncovered($library, SlideConditionType::LedFormat, $formatCodes[$club->id] ?? [])),
            );
        }

        $infront = $slides->filter(fn (Slide $slide): bool => $slide->scope === SlideScope::Infront
            && $slide->document_type->fits(DocumentType::Network));
        $networkTiers = [];
        $networkFormats = [];

        foreach ($clubs as $club) {
            array_push($networkTiers, ...$tierCodes[$club->id] ?? []);
            array_push($networkFormats, ...$formatCodes[$club->id] ?? []);
        }

        $network = new CompletenessRow(
            club: null,
            kpiTotal: 0,
            missingKpis: [],
            staleKpis: [],
            missingSlides: $this->missingSlides($infront, DocumentType::Network),
            uncoveredTiers: $this->names(PartnershipTier::class, SlideCoverage::uncovered($infront, SlideConditionType::PartnershipTier, $networkTiers)),
            uncoveredFormats: $this->names(LedFormat::class, SlideCoverage::uncovered($infront, SlideConditionType::LedFormat, $networkFormats)),
        );

        return new SeasonCompleteness($priceList !== null, $rows, $network);
    }

    /**
     * @param  list<array{int, int}>  $pairs  [club id, value id]
     * @param  array<int, string>  $codes  value id → code
     * @return array<int, list<string>>
     */
    private function codesByClub(array $pairs, array $codes): array
    {
        $result = [];

        foreach ($pairs as [$clubId, $valueId]) {
            if (isset($codes[$valueId])) {
                $result[$clubId][] = $codes[$valueId];
            }
        }

        return $result;
    }

    /**
     * @param  iterable<Slide>  $library
     * @return list<CompletenessRow::COVER|CompletenessRow::RECAP|CompletenessRow::CLOSING>
     */
    private function missingSlides(iterable $library, DocumentType $type): array
    {
        $recap = $type === DocumentType::Network ? DocumentLayout::NetworkRecap : DocumentLayout::ClubRecap;
        $hasCover = false;
        $hasRecap = false;
        $hasClosing = false;

        foreach ($library as $slide) {
            $hasCover = $hasCover || $slide->layout_code === DocumentLayout::Cover;
            $hasRecap = $hasRecap || $slide->layout_code === $recap;
            $hasClosing = $hasClosing || $slide->section->code === SlideSection::CLOSING;
        }

        return array_values(array_filter([
            $hasCover ? null : CompletenessRow::COVER,
            $hasRecap ? null : CompletenessRow::RECAP,
            $hasClosing ? null : CompletenessRow::CLOSING,
        ]));
    }

    /**
     * Names of the KPI of every club not updated for more than 6 months (D-492, D-507), in the order of
     * the definitions.
     *
     * @param  list<int>  $clubIds
     * @param  array<int, KpiDefinition>  $definitions  the active ones, in order
     * @return array<int, list<string>>
     */
    private function staleKpis(Season $season, array $clubIds, array $definitions, Carbon $now): array
    {
        if ($clubIds === []) {
            return [];
        }

        $stale = [];

        foreach (ClubKpiValue::query()->where('season_id', $season->id)->whereIn('club_id', $clubIds)->get() as $value) {
            if ($value->isStale($now)) {
                $stale[$value->club_id][$value->kpi_definition_id] = true;
            }
        }

        $result = [];

        foreach ($stale as $clubId => $ids) {
            foreach ($definitions as $definition) {
                if (isset($ids[$definition->id])) {
                    $result[$clubId][] = $definition->name;
                }
            }
        }

        return $result;
    }

    /**
     * Names of tiers or formats by code, in the order of the catalogue.
     *
     * @param  class-string<PartnershipTier>|class-string<LedFormat>  $model
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function names(string $model, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return array_values($model::query()->whereIn('code', $codes)->orderBy('sort_order')->orderBy('name')->pluck('name')->all());
    }
}
