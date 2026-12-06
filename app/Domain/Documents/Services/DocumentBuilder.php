<?php

namespace App\Domain\Documents\Services;

use App\Domain\Content\Data\ClubKpiSet;
use App\Domain\Content\Data\ComposedSlide;
use App\Domain\Content\Data\CompositionInput;
use App\Domain\Content\Data\CustomSlide;
use App\Domain\Content\Data\LayoutOptions;
use App\Domain\Content\Data\SlideInstance;
use App\Domain\Content\Services\DocumentComposer;
use App\Domain\Content\Services\LayoutTexts;
use App\Domain\Content\Services\LedMockups;
use App\Domain\Documents\Data\BuiltDocument;
use App\Domain\Documents\Data\DocumentPage;
use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Data\NetworkRecap;
use App\Domain\Documents\Data\PdfMetadata;
use App\Domain\Documents\Data\RecapRow;
use App\Domain\Documents\Data\RecapTotals;
use App\Domain\Documents\Data\StaticSlidePage;
use App\Domain\Documents\Exceptions\DocumentNotComposable;
use App\Domain\Documents\Layouts\CampaignKpisLayout;
use App\Domain\Documents\Layouts\ClubKpisLayout;
use App\Domain\Documents\Layouts\CoverLayout;
use App\Domain\Documents\Layouts\CustomBlocksLayout;
use App\Domain\Documents\Layouts\DigitalClubLayout;
use App\Domain\Documents\Layouts\DigitalFiguresLayout;
use App\Domain\Documents\Layouts\InvolvedClubsLayout;
use App\Domain\Documents\Layouts\LedMockupLayout;
use App\Domain\Documents\Layouts\NetworkKpisLayout;
use App\Domain\Documents\Layouts\NetworkRecapLayout;
use App\Domain\Documents\Layouts\RecapStyle;
use App\Domain\Files\Services\FileDerivatives;
use App\Enums\DiscountType;
use App\Enums\DocumentLayout;
use App\Enums\DocumentType;
use App\Enums\LayoutTextKey;
use App\Enums\ProposalStatus;
use App\Enums\SlideKind;
use App\Models\Club;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\ProposalVersionClub;
use App\Models\ProposalVersionClubSeat;
use App\Models\Season;
use App\Models\Slide;
use App\Models\StoredFile;
use App\Support\Amounts;
use App\Support\Documents\DocumentNumbers;
use App\Support\Text;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Composes the document of a group of variants (M09 §6; D-111, D-396, D-403…D-405, D-413…D-416;
 * DM-04) from the frozen versions of its approved variants: after the choice of the client only the
 * chosen one is approved, so a regeneration contains only that variant (D-414).
 *
 * - Slides: DocumentComposer on those versions (one implementation of the composition), only those
 *   included by the choice frozen with the versions (mode and excluded slides, D-418, D-419).
 * - Cover: the logo of the client frozen on the first version, the date of its approval (D-252).
 * - Recap: one per variant, "Proposta A" above the table when there are two or more variants; the
 *   network grid for the network document, the same grid in the colour of the club for the club
 *   document (D-415); the values are the frozen ones, never recalculated (D-198).
 * - Static slides: their image.
 * - LED simulation (DM-06, D-398, D-423…D-425): one page per pair of club and format, the photo of
 *   the club (or the generic one of Infront) with the frozen logo of the client on the LED; without
 *   a configuration or a logo the page is skipped and listed in the page model (D-427).
 * - Slides composed with blocks (DM-07, D-399, D-428): the content frozen with the versions drawn on
 *   the background "Slide personalizzata" of the library (CustomBlocksLayout).
 *
 * - KPI (F6-03; D-493, D-500…D-503): the snapshot keeps the KPI of the campaign of every variant, the
 *   KPI in force of the clubs of the document and the network sums; the clubs without KPI are in the
 *   page model ("kpi_warnings"), they never stop the document.
 * - Clubs involved and network KPI (F7-02): the clubs of the document (of the competition of the
 *   condition, D-251) with their logos, and the network sums of fans, live audience and stadium
 *   spectators of the same KPI in force of the snapshot; "n.d." for a sum without values (D-520).
 * - KPI of the campaign (F7-03): one page per variant from its frozen version; digital key figures:
 *   the five social networks of the clubs, 12 per page, the totals on the last one.
 * - Coverage (F6-04; D-508): the tiers and formats without a slide that covers them are in the page
 *   model ("coverage_warnings"); they never stop the document.
 *
 * A missing cover or recap, or a background without its image, stops the generation with a clear
 * message (DocumentNotComposable, D-416).
 */
final class DocumentBuilder
{
    /** D-093: one spot every 15 seconds. */
    private const SPOT_SECONDS = 15;

    /** C7: system times are shown in the time of Rome. */
    private const TIMEZONE = 'Europe/Rome';

    public function __construct(
        private readonly DocumentComposer $composer,
        private readonly LedMockups $ledMockups,
        private readonly CustomSlideImages $customImages,
        private readonly LayoutTexts $texts,
        private readonly FileDerivatives $derivatives,
    ) {}

    public function build(ProposalGroup $group): BuiltDocument
    {
        $variants = Proposal::query()
            ->where('proposal_group_id', $group->id)
            ->where('status', ProposalStatus::Approved->value)
            ->whereNotNull('current_version_id')
            ->orderBy('variant_letter')
            ->with(['season', 'currentVersion'])
            ->get();

        /** @var array<string, ProposalVersion> $versions */
        $versions = [];

        foreach ($variants as $variant) {
            if ($variant->currentVersion !== null) {
                $versions[(string) $variant->variant_letter] = $variant->currentVersion;
            }
        }

        /** @var Proposal|null $first */
        $first = $variants->first();
        $season = $first?->season;

        if ($first === null || $versions === [] || ! $season instanceof Season) {
            throw DocumentNotComposable::noApprovedVariants();
        }

        /** @var ProposalVersion $firstVersion */
        $firstVersion = $versions[array_key_first($versions)];
        $composition = $this->composer->compose(CompositionInput::fromVersions($season, $versions));
        $type = $composition->documentType;

        if ($type === null) {
            throw DocumentNotComposable::noApprovedVariants();
        }

        $this->ensureMandatorySlides($composition->slides, $type, $season);

        $rows = $this->clubRows(array_values($versions));
        $pages = [];
        $model = [];
        $skipped = [];

        foreach ($composition->includedSlides() as $composed) {
            foreach ($composed->instances as $instance) {
                $built = $this->pages($composed, $instance, $type, $versions, $rows, $firstVersion, $composition->kpis, $season);

                if ($built === null) {
                    $skipped[] = ['slide_id' => $composed->slide->id, 'layout' => $composed->slide->layout_code?->value, 'club_id' => $instance->clubId, 'format' => $instance->formatCode];

                    continue;
                }

                array_push($pages, ...$built);
                $model[] = [
                    'slide_id' => $composed->slide->id,
                    'custom_slide_id' => $composed->custom?->id,
                    'title' => $composed->title(),
                    'layout' => $composed->slide->layout_code?->value,
                    'variant' => $instance->variantLetter,
                    'club_id' => $instance->clubId,
                    'format' => $instance->formatCode,
                    'pages' => count($built),
                ];
            }
        }

        $clientName = (string) ($firstVersion->client_name ?? '');

        return new BuiltDocument(
            type: $type,
            firstProposal: $first,
            firstVersion: $firstVersion,
            pages: $pages,
            metadata: new PdfMetadata(
                Text::get('documents.metadata.title', ['client' => $clientName]),
                Text::get('documents.metadata.subject', ['season' => $season->code]),
            ),
            fileName: self::fileName($clientName, $type, $rows, $season, $firstVersion),
            pageModel: [
                'variants' => array_map(fn (string $letter, ProposalVersion $version): array => [
                    'letter' => $letter,
                    'proposal_id' => $version->proposal_id,
                    'version_id' => $version->id,
                    'version' => $version->number,
                ], array_keys($versions), array_values($versions)),
                'document_mode' => $composition->selection->mode->value,
                'excluded_slide_ids' => array_values(array_map(
                    fn (ComposedSlide $composed): int => $composed->slide->id,
                    array_filter($composition->slides, fn (ComposedSlide $composed): bool => ! $composed->included && $composed->custom === null),
                )),
                'excluded_custom_slide_ids' => array_values(array_map(
                    fn (ComposedSlide $composed): int => (int) $composed->custom?->id,
                    array_filter($composition->slides, fn (ComposedSlide $composed): bool => ! $composed->included && $composed->custom !== null),
                )),
                'slides' => $model,
                'skipped' => $skipped,
                'warnings' => $composition->warnings,
                'kpi_warnings' => $composition->kpiWarnings(),
                'coverage_warnings' => $composition->coverageWarnings(),
            ],
            kpiSnapshot: self::kpis($versions, $composition->kpis),
        );
    }

    /**
     * D-416: without cover or recap the document is not generated.
     *
     * @param  list<ComposedSlide>  $slides
     */
    private function ensureMandatorySlides(array $slides, DocumentType $type, Season $season): void
    {
        $layouts = array_map(fn (ComposedSlide $slide): ?DocumentLayout => $slide->slide->layout_code, $slides);
        $recap = $type === DocumentType::Network ? DocumentLayout::NetworkRecap : DocumentLayout::ClubRecap;
        $document = mb_strtolower($type->label());
        $missing = [];

        if (! in_array(DocumentLayout::Cover, $layouts, true)) {
            $missing[] = Text::get('content.composition.missing_cover', ['document' => $document]);
        }

        if (! in_array($recap, $layouts, true)) {
            $missing[] = Text::get('content.composition.missing_recap', ['document' => $document]);
        }

        if ($missing !== []) {
            throw DocumentNotComposable::missingSlides($missing, $season->code);
        }
    }

    /**
     * The pages of one instance of a slide; null for a LED simulation that cannot be drawn (D-427).
     *
     * @param  array<string, ProposalVersion>  $versions
     * @param  array<int, list<ProposalVersionClub>>  $rows  version id → club rows
     * @return list<DocumentPage>|null
     */
    private function pages(ComposedSlide $composed, SlideInstance $instance, DocumentType $type, array $versions, array $rows, ProposalVersion $firstVersion, ?ClubKpiSet $kpis, Season $season): ?array
    {
        $slide = $composed->slide;

        if ($composed->custom !== null) {
            return [$this->customPage($composed->custom, $slide)];
        }

        if ($slide->kind === SlideKind::Static || $slide->layout_code === null) {
            return [new StaticSlidePage($this->slideImage($slide->image_file_id, $slide->title))];
        }

        if ($slide->layout_code === DocumentLayout::LedMockup) {
            $page = $this->ledPage($instance, $firstVersion);

            return $page !== null ? [$page] : null;
        }

        $background = $this->slideImage($slide->image_file_id, $slide->title);
        // F6-05 (D-250, D-509…D-512): the options of the slide as they are at this generation.
        $options = $slide->layoutOptions();

        if ($slide->layout_code === DocumentLayout::Cover) {
            return [CoverLayout::page(
                $background,
                $type,
                $firstVersion->frozen_at?->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y') ?? '',
                $this->filePath($firstVersion->client_logo_file_id),
                $options->logoBox,
                $options->dateColor,
            )];
        }

        if ($slide->layout_code === DocumentLayout::InvolvedClubs || $slide->layout_code === DocumentLayout::NetworkKpis) {
            return [$this->clubsPage($composed, $background, $options, $kpis)];
        }

        if ($slide->layout_code === DocumentLayout::DigitalFigures) {
            return $this->digitalPages($composed, $background, $options, $kpis);
        }

        if ($slide->layout_code === DocumentLayout::ClubKpis || $slide->layout_code === DocumentLayout::DigitalClub) {
            return [$this->clubKpisPage($slide, $background, $options, $kpis)];
        }

        $version = $versions[(string) $instance->variantLetter] ?? null;

        if ($version === null) {
            return [];
        }

        $title = count($versions) > 1 ? Text::get('documents.recap.variant_title', ['letter' => (string) $instance->variantLetter]) : null;
        $clubRows = $rows[$version->id] ?? [];

        if ($slide->layout_code === DocumentLayout::CampaignKpis) {
            return [$this->campaignPage($version, $clubRows, $composed->competitionTiers, $background, $options, $season, $title)];
        }

        if ($slide->layout_code === DocumentLayout::ClubRecap) {
            $club = $clubRows[0]->club ?? null;

            return NetworkRecapLayout::pages(
                $this->clubRecap($version, $clubRows),
                $background,
                RecapStyle::club($options->accentColor ?? $club?->primary_color, (string) $club?->name, $options->textColor),
                $title,
            );
        }

        return NetworkRecapLayout::pages($this->networkRecap($version, $clubRows), $background, RecapStyle::network($options->textColor), $title);
    }

    /**
     * Clubs involved and network KPI (F7-02; layout-dinamici §4.2, §4.3): the clubs of the document in
     * its order, only those of the competition of the condition of the slide (D-251), and for the KPI
     * the network sums of the same clubs from the KPI in force (ClubKpiSet, the ones of the snapshot).
     * A sum without any club with the value is "n.d." (D-520).
     */
    private function clubsPage(ComposedSlide $composed, string $background, LayoutOptions $options, ?ClubKpiSet $kpis): LayoutPage
    {
        $layout = $composed->slide->layout_code;
        $figures = $kpis?->clubsIn($composed->competitionTiers) ?? [];
        $models = Club::query()->whereKey(array_keys($figures))->get()->keyBy('id');
        $clubs = [];

        foreach ($figures as $clubId => $figure) {
            /** @var Club|null $club */
            $club = $models->get($clubId);
            $clubs[] = [
                'name' => $club === null ? $figure->clubName : ($layout === DocumentLayout::InvolvedClubs ? $club->short_name : $club->name),
                'logo' => $this->filePath($club?->logo_file_id),
            ];
        }

        if ($layout === DocumentLayout::InvolvedClubs) {
            return InvolvedClubsLayout::page($background, $clubs, $options->textColor);
        }

        $sums = $kpis?->networkIn($composed->competitionTiers) ?? [];

        return NetworkKpisLayout::page(
            $background,
            $clubs,
            array_map(
                fn (string $code): ?int => isset($sums[$code]) && $sums[$code]->clubIds !== [] ? $sums[$code]->sum : null,
                NetworkKpisLayout::KPI_CODES,
            ),
            $this->texts->get(LayoutTextKey::MissingValue),
            $options->textColor,
        );
    }

    /**
     * Digital key figures (F7-03; layout-dinamici §4.5): the five social networks of the clubs of the
     * document (of the competition of the condition, D-251) from the KPI in force of the snapshot, and
     * the network sums of the same clubs; 12 clubs per page, the totals on the last one.
     *
     * @return list<LayoutPage>
     */
    private function digitalPages(ComposedSlide $composed, string $background, LayoutOptions $options, ?ClubKpiSet $kpis): array
    {
        $figures = $kpis?->clubsIn($composed->competitionTiers) ?? [];
        $models = Club::query()->whereKey(array_keys($figures))->get()->keyBy('id');
        $clubs = [];

        foreach ($figures as $clubId => $figure) {
            /** @var Club|null $club */
            $club = $models->get($clubId);
            $clubs[] = [
                'name' => $club->name ?? $figure->clubName,
                'logo' => $this->filePath($club?->logo_file_id),
                'values' => array_map(fn (string $code): ?int => $figure->kpis[$code]->value ?? null, DigitalFiguresLayout::KPI_CODES),
            ];
        }

        $sums = $kpis?->networkIn($composed->competitionTiers) ?? [];

        return DigitalFiguresLayout::pages(
            $background,
            $clubs,
            array_map(fn (string $code): ?int => isset($sums[$code]) && $sums[$code]->clubIds !== [] ? $sums[$code]->sum : null, DigitalFiguresLayout::KPI_CODES),
            $this->texts->get(LayoutTextKey::MissingValue),
            $options->textColor,
        );
    }

    /**
     * KPI and digital figures of the club of the club document (F7-04; layout-dinamici §4.6, §4.7) from
     * the KPI in force of the snapshot (D-500): the club of the slide, or the only club of the document.
     * The values default to the colour of the club for the KPI grid (D-250); the note of the sources
     * lists source and period of the values shown (D-203); a missing value is "n.d." (D-520).
     */
    private function clubKpisPage(Slide $slide, string $background, LayoutOptions $options, ?ClubKpiSet $kpis): LayoutPage
    {
        $clubs = $kpis->clubs ?? [];
        $figures = $slide->club_id !== null ? ($clubs[$slide->club_id] ?? null) : (array_values($clubs)[0] ?? null);
        $missing = $this->texts->get(LayoutTextKey::MissingValue);
        $values = [];

        foreach ($figures->kpis ?? [] as $code => $figure) {
            $values[$code] = $figure->value;
        }

        if ($slide->layout_code === DocumentLayout::DigitalClub) {
            return DigitalClubLayout::page($background, $values, $missing, $options->accentColor, $options->textColor);
        }

        $sources = [];

        foreach (ClubKpisLayout::KPI_CODES as $code) {
            $figure = $figures->kpis[$code] ?? null;

            if ($figure !== null) {
                $sources[] = ['source' => $figure->source, 'period' => $figure->period];
            }
        }

        $club = $figures !== null ? Club::query()->find($figures->clubId) : null;

        return ClubKpisLayout::page(
            $background,
            array_map(fn (string $code): ?int => $values[$code] ?? null, ClubKpisLayout::KPI_CODES),
            $sources === [] ? '' : $this->texts->render(LayoutTextKey::SourcesNote, ['{fonti}' => ClubKpisLayout::sources($sources)]),
            $missing,
            $options->accentColor ?? $club?->primary_color,
            $options->textColor,
        );
    }

    /**
     * KPI of the campaign of a variant (F7-03; layout-dinamici §4.4) from its frozen version: months and
     * period of the campaign, and the teams, matches and spots of its club rows; with a condition on the
     * competition only the rows of that competition (D-251). The top matches are those of the version,
     * counted only in the competitions with the KPI (D-036): the sentence mentions them only when the
     * clubs of the slide play in such a competition.
     *
     * @param  list<ProposalVersionClub>  $clubRows
     * @param  list<int>  $tiers
     */
    private function campaignPage(ProposalVersion $version, array $clubRows, array $tiers, string $background, LayoutOptions $options, Season $season, ?string $title): LayoutPage
    {
        $rows = $tiers === []
            ? $clubRows
            : array_values(array_filter($clubRows, fn (ProposalVersionClub $row): bool => in_array($row->edition?->competition->tier, $tiers, true)));
        $matches = 0;
        $spots = 0;
        $topApplicable = false;

        foreach ($rows as $row) {
            $count = (int) $row->home_matches;
            $matches += $count;
            $seconds = self::ledSeconds($row);
            $spots += $seconds !== null ? intdiv($seconds, self::SPOT_SECONDS) * $count : 0;
            $topApplicable = $topApplicable || $row->edition?->competition->has_top_match_kpi === true;
        }

        if ($tiers === []) {
            // The whole proposal: the totals frozen on the version (D-111).
            $matches = $version->total_matches ?? $matches;
            $spots = $version->total_spots ?? $spots;
        }

        $teams = count(array_unique(array_map(fn (ProposalVersionClub $row): int => $row->club_id, $rows)));
        $top = $topApplicable ? $version->top_matches : null;
        $months = $version->campaign_months;
        $start = $version->campaign_starts_on;
        $end = $start !== null && $months !== null && $months > 0 ? $start->copy()->addMonthsNoOverflow($months - 1) : null;
        $sentence = $top !== null
            ? $this->texts->render(LayoutTextKey::TopMatchesSentence, ['{partite}' => DocumentNumbers::integer($matches), '{top}' => DocumentNumbers::integer($top)])
            : $this->texts->render(LayoutTextKey::MatchesSentence, ['{partite}' => DocumentNumbers::integer($matches)]);

        return CampaignKpisLayout::page(
            backgroundPath: $background,
            months: $months,
            start: $end !== null ? $start : null,
            end: $end,
            teams: $teams,
            matches: $matches,
            spots: $spots,
            season: $season->code,
            sentence: $sentence,
            missing: $this->texts->get(LayoutTextKey::MissingValue),
            title: $title,
            textColor: $options->textColor,
        );
    }

    /**
     * Network recap of a frozen version: a row per club (name, logo, "TOP PARTNER · 1ª fila"), a row
     * per hospitality variant under its club (layout-dinamici §4.8).
     *
     * @param  list<ProposalVersionClub>  $clubRows
     */
    private function networkRecap(ProposalVersion $version, array $clubRows): NetworkRecap
    {
        $rows = [];

        foreach ($clubRows as $row) {
            $seconds = self::ledSeconds($row);
            $rows[] = new RecapRow(
                label: $row->club->name,
                logoPath: $this->filePath($row->club->logo_file_id),
                format: self::format($row),
                matches: $seconds !== null ? (int) $row->home_matches : null,
                secondsPerMatch: $seconds,
                spotsPerMatch: $seconds !== null ? intdiv($seconds, self::SPOT_SECONDS) : null,
                listPrice: (string) ($row->club_total ?? '0.00'),
            );
            array_push($rows, ...self::hospitalityRows($row));
        }

        return new NetworkRecap(
            $rows,
            self::totals($version, $clubRows),
            $this->texts->get(LayoutTextKey::RelegationNote),
            $this->texts->get(LayoutTextKey::VatNote),
        );
    }

    /**
     * Club recap of a frozen version (D-415): partnership, LED and hospitality rows of the club, only
     * those present; no price per row, the merged cell carries the total.
     *
     * @param  list<ProposalVersionClub>  $clubRows
     */
    private function clubRecap(ProposalVersion $version, array $clubRows): NetworkRecap
    {
        $rows = [];

        foreach ($clubRows as $row) {
            $tier = $row->partnershipTier;

            if ($tier !== null && ! $tier->is_free_package) {
                $rows[] = new RecapRow(
                    label: Text::get('documents.recap.partnership', ['tier' => $tier->name]),
                    logoPath: null,
                    format: Text::get('documents.network_recap.none'),
                    matches: null,
                    secondsPerMatch: null,
                    spotsPerMatch: null,
                    listPrice: (string) ($row->partnership_price ?? '0.00'),
                );
            }

            $seconds = self::ledSeconds($row);

            if ($seconds !== null && $row->ledFormat !== null) {
                $rows[] = new RecapRow(
                    label: Text::get('documents.recap.led'),
                    logoPath: null,
                    format: $row->ledFormat->name,
                    matches: (int) $row->home_matches,
                    secondsPerMatch: $seconds,
                    spotsPerMatch: intdiv($seconds, self::SPOT_SECONDS),
                    listPrice: (string) ($row->led_price ?? '0.00'),
                );
            }

            array_push($rows, ...self::hospitalityRows($row));
        }

        return new NetworkRecap($rows, self::totals($version, $clubRows), null, $this->texts->get(LayoutTextKey::VatNote));
    }

    private static function ledSeconds(ProposalVersionClub $row): ?int
    {
        $seconds = (int) ($row->led_seconds_per_match ?? 0);

        return $row->led_format_id !== null && $seconds > 0 ? $seconds : null;
    }

    /**
     * "{LIVELLO} PARTNER · {format}" with a partnership, the format alone with the Libera, "—" with
     * neither (layout-dinamici §4.8).
     */
    private static function format(ProposalVersionClub $row): string
    {
        $parts = [];
        $tier = $row->partnershipTier;

        if ($tier !== null && ! $tier->is_free_package) {
            $parts[] = mb_strtoupper(Text::get('documents.recap.partnership', ['tier' => $tier->name]));
        }

        if (self::ledSeconds($row) !== null && $row->ledFormat !== null) {
            $parts[] = $row->ledFormat->name;
        }

        return $parts === [] ? Text::get('documents.network_recap.none') : implode(' · ', $parts);
    }

    /**
     * @return list<RecapRow>
     */
    private static function hospitalityRows(ProposalVersionClub $row): array
    {
        $rows = [];

        foreach ($row->seats as $seat) {
            /** @var ProposalVersionClubSeat $seat */
            if ($seat->seats <= 0) {
                continue;
            }

            $rows[] = new RecapRow(
                label: Text::get($seat->seats === 1 ? 'documents.recap.hospitality_one' : 'documents.recap.hospitality', ['variant' => $seat->variant->name, 'seats' => (string) $seat->seats]),
                logoPath: null,
                format: '',
                matches: null,
                secondsPerMatch: null,
                spotsPerMatch: null,
                listPrice: (string) ($seat->price ?? '0.00'),
                isHospitality: true,
            );
        }

        return $rows;
    }

    /**
     * Totals of the LED (matches, seconds and spots of the season) and the frozen amounts.
     *
     * @param  list<ProposalVersionClub>  $clubRows
     */
    private static function totals(ProposalVersion $version, array $clubRows): RecapTotals
    {
        $matches = 0;
        $seconds = 0;
        $spots = 0;

        foreach ($clubRows as $row) {
            $perMatch = self::ledSeconds($row);

            if ($perMatch === null) {
                continue;
            }

            $count = (int) $row->home_matches;
            $matches += $count;
            $seconds += $perMatch * $count;
            $spots += intdiv($perMatch, self::SPOT_SECONDS) * $count;
        }

        $label = match ($version->discount_type) {
            DiscountType::Percent => Text::get('documents.network_recap.discount_percent', ['value' => Amounts::italian((string) $version->discount_value)]),
            DiscountType::Amount => Text::get('documents.network_recap.discount_amount', ['value' => DocumentNumbers::amount((string) $version->discount_amount)]),
            null => null,
        };

        return new RecapTotals(
            $matches,
            $seconds,
            $spots,
            $version->list_total,
            $label,
            $version->final_total ?? $version->list_total,
        );
    }

    /**
     * The club rows of every version, with what the recaps read.
     *
     * @param  list<ProposalVersion>  $versions
     * @return array<int, list<ProposalVersionClub>>
     */
    private function clubRows(array $versions): array
    {
        $rows = [];

        foreach ($versions as $version) {
            $rows[$version->id] = array_values($version->clubs()
                ->with(['club', 'partnershipTier', 'ledFormat', 'seats.variant', 'edition.competition'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->all());
        }

        return $rows;
    }

    /**
     * KPI snapshot of the document (D-111, D-204, D-493, D-500, D-501): the KPI of the campaign of
     * every variant as frozen on its version, the KPI in force of the clubs of the document when it is
     * generated (regeneration included) and the network sums. The document keeps them even if the data
     * change later (M08-CA7).
     *
     * @param  array<string, ProposalVersion>  $versions
     * @return array<string, mixed>
     */
    private static function kpis(array $versions, ?ClubKpiSet $kpis): array
    {
        $campaign = [];

        foreach ($versions as $letter => $version) {
            $campaign[$letter] = [
                'campaign_starts_on' => $version->campaign_starts_on?->toDateString(),
                'campaign_months' => $version->campaign_months,
                'total_matches' => $version->total_matches,
                'total_spots' => $version->total_spots,
                'top_matches' => $version->top_matches,
                'list_total' => $version->list_total,
                'final_total' => $version->final_total,
            ];
        }

        $clubs = $kpis?->snapshot() ?? ['clubs' => [], 'network' => []];

        return [
            'version' => ClubKpiSet::SNAPSHOT_VERSION,
            'campaign' => $campaign,
            'clubs' => $clubs['clubs'],
            'network' => $clubs['network'],
        ];
    }

    /**
     * M09 RB-09: Infront_Proposta_[Cliente]_[Club o Network]_[Stagione]_v[n].pdf.
     *
     * @param  array<int, list<ProposalVersionClub>>  $rows
     */
    private static function fileName(string $client, DocumentType $type, array $rows, Season $season, ProposalVersion $version): string
    {
        $club = null;

        foreach ($rows as $versionRows) {
            $club ??= $versionRows[0]->club ?? null;
        }

        $target = $type === DocumentType::Club && $club instanceof Club ? $club->short_name : 'Network';
        $part = fn (string $value): string => trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii($value)), '-');

        return implode('_', array_filter([
            'Infront',
            'Proposta',
            $part($client),
            $part($target),
            $part($season->code),
            'v'.($version->number ?? 1),
        ], fn (string $value): bool => $value !== '')).'.pdf';
    }

    /**
     * Path of the image of a slide for the PDF: its JPEG q85, made at the first document and reused
     * afterwards (D-310), so that the pipeline only copies it.
     */
    private function slideImage(?int $fileId, string $title): string
    {
        if ($fileId === null) {
            throw DocumentNotComposable::slideWithoutImage($title);
        }

        $file = StoredFile::query()->find($fileId);

        if ($file === null || $this->filePath($file->id) === null) {
            throw DocumentNotComposable::fileMissing($title);
        }

        return $this->filePath($this->derivatives->slideJpeg($file)->id) ?? throw DocumentNotComposable::fileMissing($title);
    }

    /**
     * The LED simulation of a club and a format (D-398, D-423…D-425): null without the configuration
     * of the club or the generic one, or without the logo of the client (D-427).
     */
    private function ledPage(SlideInstance $instance, ProposalVersion $firstVersion): ?LayoutPage
    {
        if ($instance->clubId === null || $instance->formatCode === null) {
            return null;
        }

        $setting = $this->ledMockups->settingFor($instance->clubId, $instance->formatCode);
        $logo = StoredFile::query()->find($firstVersion->client_logo_file_id);
        $logoPath = $this->filePath($logo?->id);
        $photoPath = $this->filePath($setting?->photo_file_id);

        if ($setting === null || $logo === null || $logoPath === null || $photoPath === null) {
            return null;
        }

        return LedMockupLayout::page(
            photoPath: $photoPath,
            photoWidth: (int) $setting->photo->width,
            photoHeight: (int) $setting->photo->height,
            areas: $setting->areas,
            style: LedMockups::styleForFormat($instance->formatCode),
            logoPath: $logoPath,
            logoWidth: (int) $logo->width,
            logoHeight: (int) $logo->height,
            color: LogoStripColor::of($logoPath),
            logoHeightPercent: $setting->logo_height_percent,
            spacing: $setting->spacing,
        );
    }

    /**
     * A slide composed with blocks on its background (D-428): the images that are missing on the disk
     * are left out by the layout.
     */
    private function customPage(CustomSlide $custom, Slide $background): LayoutPage
    {
        return CustomBlocksLayout::page($this->slideImage($background->image_file_id, $background->title), $custom, $this->customImages->files($custom));
    }

    /**
     * Absolute path of a stored file on the private disk, null without a file.
     */
    private function filePath(?int $fileId): ?string
    {
        if ($fileId === null) {
            return null;
        }

        $file = StoredFile::query()->find($fileId);

        if ($file === null) {
            return null;
        }

        $path = Storage::disk(StoredFile::DISK)->path($file->path);

        return is_file($path) ? $path : null;
    }
}
