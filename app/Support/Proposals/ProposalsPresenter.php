<?php

namespace App\Support\Proposals;

use App\Domain\Inventory\Data\ClubSellability;
use App\Domain\Inventory\Data\SellableOption;
use App\Domain\Proposals\Data\CampaignKpis;
use App\Domain\Proposals\Data\ClubEvaluation;
use App\Domain\Proposals\Data\ClubPriceChange;
use App\Domain\Proposals\Data\ClubsCopied;
use App\Domain\Proposals\Data\DraftEvaluation;
use App\Domain\Proposals\Data\DraftPriceChanges;
use App\Domain\Proposals\Data\ProposalDuplicated;
use App\Domain\Proposals\Data\SpecialRequestData;
use App\Domain\Proposals\Services\ProposalPeriod;
use App\Domain\Proposals\Services\ProposalVariants;
use App\Domain\Settings\Services\Settings;
use App\Domain\Sports\Data\MatchCount;
use App\Enums\CompetitionType;
use App\Enums\MatchesSource;
use App\Enums\ProposalStatus;
use App\Models\Client;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CommoditySector;
use App\Models\HospitalityVariant;
use App\Models\LedFormat;
use App\Models\PartnershipTier;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\Season;
use App\Models\User;
use App\Support\Amounts;
use App\Support\Clients\ClientsPresenter;
use App\Support\LedDuration;
use App\Support\Text;
use Illuminate\Support\Carbon;

/**
 * Props of the configurator pages (F4-02…F4-05): "Nuova proposta", a draft (steps 1–5) and "Le mie
 * proposte", with the outcome of "Copia su altri club" and "Duplica proposta". Prices, totals, matches, residuals and errors are always the server's
 * (CLAUDE.md §4): the page only shows them; dates of the period are sent both as "Y-m-d" (fields)
 * and in Italian (texts); system timestamps in Europe/Rome (C7).
 */
final class ProposalsPresenter
{
    public const TIMEZONE = 'Europe/Rome';

    /**
     * Clients the agent can choose (M05 F-02, FL-01; D-366, D-368): his own, active and not merged.
     * The search with suggestions runs in the page, on this list.
     *
     * @return array<int, array{value: string, label: string, vatNumber: string|null, sector: string}>
     */
    public static function clientOptions(User $agent): array
    {
        return Client::query()
            ->visibleTo($agent)
            ->where('owner_id', $agent->id)
            ->where('is_active', true)
            ->whereNull('merged_into_id')
            ->with('sector')
            ->orderBy('company_name')
            ->get()
            ->map(fn (Client $client): array => [
                'value' => (string) $client->id,
                'label' => $client->company_name,
                'vatNumber' => $client->vat_number,
                'sector' => ClientsPresenter::sectorLabel($client),
            ])
            ->values()
            ->all();
    }

    /**
     * Seasons of step 2 (not closed) with their limits and the defaults of the period (D-375).
     *
     * @return array<int, array{value: string, label: string, startsOn: string, endsOn: string, range: string, defaultStartsOn: string, defaultEndsOn: string}>
     */
    public static function seasonOptions(ProposalPeriod $period): array
    {
        return $period->seasons()
            ->map(fn (Season $season): array => [
                'value' => (string) $season->id,
                'label' => $season->code,
                'startsOn' => $season->starts_on->toDateString(),
                'endsOn' => $season->ends_on->toDateString(),
                'range' => Text::get('ui.proposals.period.season_range', [
                    'from' => $season->starts_on->format('d/m/Y'),
                    'to' => $season->ends_on->format('d/m/Y'),
                ]),
                'defaultStartsOn' => ProposalPeriod::defaultStart($season),
                'defaultEndsOn' => ProposalPeriod::defaultEnd($season),
            ])
            ->values()
            ->all();
    }

    /**
     * Clubs of step 3 (M06 RB-09, D-085): the selectable clubs of the season with their league and
     * the options shown at step 4 (available, or sold out and not selectable; "not managed" and "not
     * available" are hidden, FL-02, ux-architettura §4.5), with residuals and list prices.
     *
     * @param  list<ClubSellability>  $clubs
     * @return array<int, array<string, mixed>>
     */
    public static function clubOptions(?Season $season, array $clubs): array
    {
        $leagues = $season !== null ? self::leagues($season) : [];
        $options = [];

        foreach ($clubs as $sellability) {
            $club = $sellability->club;
            $options[] = [
                'id' => $club->id,
                'name' => $club->name,
                'initials' => self::initials($club),
                'competition' => $leagues[$club->id] ?? null,
                'tiers' => array_map(fn (SellableOption $option): array => [
                    ...self::option($option),
                    'isFree' => $option->isFreePackage,
                    'price' => $option->listPrice !== null ? Amounts::italian($option->listPrice) : null,
                ], ClubSellability::visible($sellability->partnership)),
                'formats' => array_map(fn (SellableOption $option): array => [
                    ...self::option($option),
                    'remainingLabel' => $option->remaining !== null ? LedDuration::format($option->remaining) : null,
                ], ClubSellability::visible($sellability->led)),
                'variants' => array_map(fn (SellableOption $option): array => [
                    ...self::option($option),
                    'price' => $option->listPrice !== null ? Amounts::italian($option->listPrice) : null,
                ], ClubSellability::visible($sellability->hospitality)),
            ];
        }

        return $options;
    }

    /**
     * @return array{id: int, name: string, status: string, statusLabel: string, remaining: int|null}
     */
    private static function option(SellableOption $option): array
    {
        return [
            'id' => $option->valueId,
            'name' => $option->name,
            'status' => $option->status->value,
            'statusLabel' => $option->status->label(),
            'remaining' => $option->remaining,
        ];
    }

    /**
     * League of each club in the season (D-185: one per club), by club id.
     *
     * @return array<int, string>
     */
    private static function leagues(Season $season): array
    {
        return ClubEnrollment::query()
            ->whereHas('competitionSeason', fn ($query) => $query
                ->where('season_id', $season->id)
                ->whereHas('competition', fn ($competition) => $competition->where('type', CompetitionType::League->value)))
            ->with('competitionSeason.competition')
            ->get()
            ->mapWithKeys(fn (ClubEnrollment $enrollment): array => [$enrollment->club_id => $enrollment->competitionSeason->competition->name])
            ->all();
    }

    private static function initials(Club $club): string
    {
        return mb_strtoupper(mb_substr($club->short_name !== '' ? $club->short_name : $club->name, 0, 3));
    }

    /**
     * One club of the draft (steps 3 and 4): what the agent chose, the matches, the club price and the
     * errors found by the server (DraftEvaluator), by field; for the summary (step 5) also the names
     * of package, format and hospitality and the spots per match.
     *
     * @param  array{tiers: array<int, string>, formats: array<int, string>, variants: array<int, string>}  $names
     * @return array<string, mixed>
     */
    private static function draftClub(ClubEvaluation $evaluation, array $names): array
    {
        $quote = $evaluation->quote;
        $data = $evaluation->data;
        $matches = $quote?->matches;
        $seats = [];

        $hospitality = [];

        foreach ($data->seats as $variantId => $count) {
            $seats[] = ['variantId' => $variantId, 'seats' => $count];

            if ($count > 0) {
                $hospitality[] = Text::get('ui.proposals.summary.seats', ['variant' => $names['variants'][$variantId] ?? '', 'count' => (string) $count]);
            }
        }

        return [
            'clubId' => $evaluation->club->id,
            'name' => $evaluation->club->name,
            'initials' => self::initials($evaluation->club),
            'competition' => $matches?->edition->competition->name,
            'selectable' => $evaluation->sellability?->isSelectable() ?? false,
            'tierId' => $data->tierId,
            'ledFormatId' => $data->ledFormatId,
            'ledSeconds' => $data->ledSeconds,
            'seats' => $seats,
            'matches' => $matches?->matches,
            'matchesLabel' => $matches === null ? null : Text::get(
                $matches->fromCalendar ? 'ui.proposals.configuration.matches_calendar' : 'ui.proposals.configuration.matches_standard',
                ['count' => (string) $matches->matches],
            ),
            // Spots per match = minutes × 4 (M06 §6): one every 15 seconds.
            'spots' => $matches !== null && $data->ledFormatId !== null ? CampaignKpis::spotsPerMatch($data->ledSeconds) * $matches->matches : null,
            'spotsPerMatch' => $data->ledFormatId !== null ? CampaignKpis::spotsPerMatch($data->ledSeconds) : null,
            'tierName' => $data->tierId !== null ? ($names['tiers'][$data->tierId] ?? null) : null,
            'formatName' => $data->ledFormatId !== null ? ($names['formats'][$data->ledFormatId] ?? null) : null,
            'ledLabel' => $data->ledFormatId !== null ? LedDuration::format($data->ledSeconds) : null,
            'hospitalityLabel' => $hospitality !== [] ? implode(', ', $hospitality) : null,
            'price' => $quote !== null ? Amounts::italian($quote->total) : null,
            'errors' => $evaluation->errors,
        ];
    }

    /**
     * A draft open in the configurator; the clubs, the total, the KPI of the campaign and the warnings
     * of the summary come from the evaluation of the server, made on the current list and residuals.
     * $review (F5-02, D-454…D-457): a variant waiting for approval changed by admin or manager; saves and
     * the copy on other clubs go to the routes of the review, without deletion, new variants or sending.
     * $revision (F5-04, D-466): the working copy of an approved variant changed by the admin, with the
     * routes of the new version.
     *
     * @return array<string, mixed>
     */
    public static function draft(Proposal $proposal, User $agent, ?DraftEvaluation $evaluation = null, bool $review = false, bool $revision = false): array
    {
        $prefix = match (true) {
            $revision => 'proposals.revision.',
            $review => 'proposals.review.',
            default => 'proposals.',
        };

        /** @var ProposalVersion $version */
        $version = $proposal->workingVersion;
        $client = $proposal->client;
        $names = $evaluation !== null && $evaluation->clubs !== [] ? self::names() : ['tiers' => [], 'formats' => [], 'variants' => []];

        return [
            'id' => $proposal->id,
            'number' => $proposal->number,
            'title' => Text::get('proposals.label', ['number' => (string) $proposal->number]),
            'lockVersion' => $proposal->lock_version,
            'savedAt' => self::time($proposal->updated_at),
            'clientId' => $client !== null ? (string) $client->id : '',
            'client' => $client !== null ? [
                'name' => $client->company_name,
                'vatNumber' => $client->vat_number,
                'sector' => ClientsPresenter::sectorLabel($client),
                // A client deactivated or merged after the draft was made stays on it, with a note.
                'selectable' => $client->is_active && ! $client->isMerged() && $client->isOwnedBy($agent),
            ] : null,
            'seasonId' => $proposal->season_id !== null ? (string) $proposal->season_id : '',
            'startsOn' => $version->starts_on?->toDateString() ?? '',
            'endsOn' => $version->ends_on?->toDateString() ?? '',
            'periodLabel' => $version->starts_on !== null && $version->ends_on !== null
                ? Text::get('ui.proposals.mine.period', ['from' => $version->starts_on->format('d/m/Y'), 'to' => $version->ends_on->format('d/m/Y')])
                : null,
            'listTotal' => Amounts::italian($evaluation !== null ? $evaluation->listTotal : $version->list_total),
            'clubs' => $evaluation !== null
                ? array_map(fn (ClubEvaluation $club): array => self::draftClub($club, $names), $evaluation->clubs)
                : [],
            'hasErrors' => $evaluation?->hasErrors() ?? false,
            // D-373: a club without elements (or no club) blocks the summary.
            'blocksSummary' => $evaluation?->blocksSummary() ?? true,
            'campaign' => $evaluation?->campaign !== null ? self::campaign($evaluation->campaign) : null,
            'warnings' => $evaluation !== null ? self::warnings($evaluation) : [],
            'saveUrl' => route($prefix.'update', $proposal),
            'deleteUrl' => $review ? null : route('proposals.destroy', $proposal),
            'newClientUrl' => route('proposals.clients.update', $proposal),
            'copyUrl' => route($prefix.'copy-clubs', $proposal),
            // DM-03a: "Invia in approvazione" of the whole group (D-395) and the last rejection, shown
            // while the agent corrects the proposal (D-412).
            'submitUrl' => ! $review && $proposal->proposal_group_id !== null ? route('proposals.groups.submit', $proposal->proposal_group_id) : null,
            'rejection' => $review ? null : self::rejection($proposal),
            // F10-02 (D-532): the special request of the group; only the agent changes it.
            'specialRequest' => self::specialRequest($proposal, ! $review),
            ...self::variants($proposal, $review, $revision),
        ];
    }

    /**
     * The special request of the group of a proposal (F10-02, D-532): tick, text, maximum length and
     * whether the page can change it.
     *
     * @return array{requested: bool, text: string, maxLength: int, editable: bool}
     */
    public static function specialRequest(Proposal $proposal, bool $editable): array
    {
        $group = $proposal->proposal_group_id !== null ? ProposalGroup::query()->find($proposal->proposal_group_id) : null;

        return [
            'requested' => $group !== null && $group->has_special_request,
            'text' => (string) $group?->special_request,
            'maxLength' => SpecialRequestData::MAX_LENGTH,
            'editable' => $editable && $group !== null,
        ];
    }

    /**
     * A frozen version in the shape of a draft (DM-03b): the summary of an approved variant shows what
     * was frozen at the approval (D-041, D-198), never a new calculation on the current list and
     * residuals. Clubs, matches, prices and KPI come from the rows and the columns of the version.
     *
     * @return array<string, mixed>
     */
    public static function frozen(Proposal $proposal, ProposalVersion $version): array
    {
        $names = self::names();
        $rows = $version->clubs()->with(['club', 'edition.competition', 'seats'])->get();
        $clubs = [];
        $ledMatches = 0;
        $fromCalendar = true;

        foreach ($rows as $row) {
            $seats = [];
            $hospitality = [];

            foreach ($row->seats as $seat) {
                $seats[] = ['variantId' => $seat->hospitality_variant_id, 'seats' => $seat->seats];
                $hospitality[] = Text::get('ui.proposals.summary.seats', ['variant' => $names['variants'][$seat->hospitality_variant_id] ?? '', 'count' => (string) $seat->seats]);
            }

            $led = $row->led_format_id !== null && $row->led_seconds_per_match !== null;

            if ($led) {
                $ledMatches += (int) $row->home_matches;
            }

            if ($row->matches_source !== MatchesSource::Calendar) {
                $fromCalendar = false;
            }

            $clubs[] = [
                'clubId' => $row->club_id,
                'name' => $row->club->name,
                'initials' => self::initials($row->club),
                'competition' => $row->edition?->competition->name,
                'selectable' => true,
                'tierId' => $row->partnership_tier_id,
                'ledFormatId' => $row->led_format_id,
                'ledSeconds' => (int) $row->led_seconds_per_match,
                'seats' => $seats,
                'matches' => $row->home_matches,
                'matchesLabel' => null,
                'spots' => $led && $row->home_matches !== null ? CampaignKpis::spotsPerMatch((int) $row->led_seconds_per_match) * $row->home_matches : null,
                'spotsPerMatch' => $led ? CampaignKpis::spotsPerMatch((int) $row->led_seconds_per_match) : null,
                'tierName' => $row->partnership_tier_id !== null ? ($names['tiers'][$row->partnership_tier_id] ?? null) : null,
                'formatName' => $row->led_format_id !== null ? ($names['formats'][$row->led_format_id] ?? null) : null,
                'ledLabel' => $led ? LedDuration::format((int) $row->led_seconds_per_match) : null,
                'hospitalityLabel' => $hospitality !== [] ? implode(', ', $hospitality) : null,
                'price' => $row->club_total !== null ? Amounts::italian($row->club_total) : null,
                'errors' => [],
            ];
        }

        $start = $version->campaign_starts_on;
        $months = $version->campaign_months;
        $sector = $version->commodity_sector_id !== null ? CommoditySector::query()->whereKey($version->commodity_sector_id)->value('name') : null;

        return [
            'id' => $proposal->id,
            'number' => $proposal->number,
            'title' => Text::get('proposals.label', ['number' => (string) $proposal->number]),
            'lockVersion' => $proposal->lock_version,
            'savedAt' => self::time($version->updated_at),
            'clientId' => $proposal->client_id !== null ? (string) $proposal->client_id : '',
            'client' => [
                'name' => (string) $version->client_name,
                'vatNumber' => null,
                'sector' => is_string($sector) ? ($version->sector_free_text !== null ? $sector.': '.$version->sector_free_text : $sector) : '',
                'selectable' => false,
            ],
            'seasonId' => $proposal->season_id !== null ? (string) $proposal->season_id : '',
            'startsOn' => $version->starts_on?->toDateString() ?? '',
            'endsOn' => $version->ends_on?->toDateString() ?? '',
            'periodLabel' => $version->starts_on !== null && $version->ends_on !== null
                ? Text::get('ui.proposals.mine.period', ['from' => $version->starts_on->format('d/m/Y'), 'to' => $version->ends_on->format('d/m/Y')])
                : null,
            'listTotal' => Amounts::italian($version->list_total),
            'clubs' => $clubs,
            'hasErrors' => false,
            'blocksSummary' => false,
            'campaign' => $start !== null && $months !== null ? [
                'clubs' => count($clubs),
                'totalMatches' => (int) $version->total_matches,
                'ledMatches' => $ledMatches,
                'totalSpots' => (int) $version->total_spots,
                'months' => $months,
                'range' => Text::get('ui.proposals.summary.kpi.range', ['from' => self::month($start), 'to' => self::month($start->copy()->addMonthsNoOverflow(max(0, $months - 1)))]),
                'topMatchesApplicable' => $version->top_matches !== null,
                'topMatches' => $version->top_matches !== null ? (string) $version->top_matches : null,
                'fromCalendar' => $fromCalendar,
            ] : null,
            'warnings' => [],
            'saveUrl' => '',
            'deleteUrl' => '',
            'newClientUrl' => '',
            'copyUrl' => '',
            'submitUrl' => null,
            'rejection' => null,
            ...self::variants($proposal),
        ];
    }

    /**
     * The review mode of the configurator (F5-02, D-454): the agent of the proposal and the way back to
     * the detail of the group.
     *
     * @return array{agent: string, groupUrl: string|null}
     */
    public static function reviewMode(Proposal $proposal): array
    {
        $agent = $proposal->agent;

        return [
            'agent' => $agent->first_name.' '.$agent->last_name,
            'groupUrl' => $proposal->proposal_group_id !== null ? route('proposals.groups.show', $proposal->proposal_group_id) : null,
        ];
    }

    /**
     * The variants of the group of a draft (D-396; DM-01): letter, number and address of each, with
     * the maximum of the settings. While the group has more variants, client and season are shared
     * and cannot change (SaveDraft).
     *
     * @return array{variantLetter: string|null, variants: list<array{id: int, letter: string, number: int, url: string, current: bool}>, sharedHeader: bool, canAddVariant: bool, maxVariants: int, addVariantUrl: string}
     */
    public static function variants(Proposal $proposal, bool $review = false, bool $revision = false): array
    {
        $variants = $proposal->proposal_group_id !== null
            ? Proposal::query()->where('proposal_group_id', $proposal->proposal_group_id)->orderBy('variant_letter')->get(['id', 'number', 'variant_letter'])
            : collect([$proposal]);
        $max = app(Settings::class)->proposalMaxVariants();
        $list = [];

        foreach ($variants as $variant) {
            $list[] = [
                'id' => $variant->id,
                'letter' => $variant->variant_letter ?? ProposalVariants::FIRST,
                'number' => $variant->number,
                // F5-04: a new version concerns one variant; the others are reached from the group.
                'url' => match (true) {
                    $revision && $proposal->proposal_group_id !== null => route('proposals.groups.show', $proposal->proposal_group_id),
                    $review => route('proposals.review.edit', $variant),
                    default => route('proposals.edit', $variant),
                },
                'current' => $variant->id === $proposal->id,
            ];
        }

        return [
            'variantLetter' => $proposal->variant_letter,
            'variants' => $list,
            'sharedHeader' => count($list) > 1,
            'canAddVariant' => ! $review && $proposal->proposal_group_id !== null && count($list) < $max,
            'maxVariants' => $max,
            'addVariantUrl' => route('proposals.variants.store', $proposal),
        ];
    }

    /**
     * Names of the values of the catalogue by id, for the summary.
     *
     * @return array{tiers: array<int, string>, formats: array<int, string>, variants: array<int, string>}
     */
    private static function names(): array
    {
        /** @var array<int, string> $tiers */
        $tiers = PartnershipTier::query()->pluck('name', 'id')->all();
        /** @var array<int, string> $formats */
        $formats = LedFormat::query()->pluck('name', 'id')->all();
        /** @var array<int, string> $variants */
        $variants = HospitalityVariant::query()->pluck('name', 'id')->all();

        return ['tiers' => $tiers, 'formats' => $formats, 'variants' => $variants];
    }

    /**
     * KPI of the campaign for the summary (M06 §6, D-093): numbers, months with their range ("Luglio
     * 2027 – Giugno 2028") and top matches: a number, "n.d." when a calendar is missing (D-320), absent
     * when no club plays a competition with the KPI (D-036).
     *
     * @return array<string, mixed>
     */
    public static function campaign(CampaignKpis $campaign): array
    {
        return [
            'clubs' => $campaign->clubs,
            'totalMatches' => $campaign->totalMatches,
            'ledMatches' => $campaign->ledMatches,
            'totalSpots' => $campaign->totalSpots,
            'months' => $campaign->campaignMonths,
            'range' => $campaign->campaignStart !== null && $campaign->campaignEnd !== null
                ? Text::get('ui.proposals.summary.kpi.range', ['from' => self::month($campaign->campaignStart), 'to' => self::month($campaign->campaignEnd)])
                : null,
            'topMatchesApplicable' => $campaign->topMatchesApplicable(),
            'topMatches' => match ($campaign->topMatchesStatus) {
                MatchCount::TOP_AVAILABLE => (string) $campaign->topMatches,
                MatchCount::TOP_NOT_AVAILABLE => Text::get('ui.proposals.summary.kpi.not_available'),
                default => null,
            },
            'fromCalendar' => $campaign->fromCalendar,
        ];
    }

    private static function month(Carbon $date): string
    {
        return Text::get('ui.proposals.summary.months.'.$date->format('n')).' '.$date->format('Y');
    }

    /**
     * Warnings of the summary (M06 §6, §9; ux-architettura §4.5), from the current evaluation: clubs
     * counted on the standard number (RB-03, D-187), top matches not available (D-320), and the errors
     * of the saved choices that are no longer valid: club no longer on sale, sold out, beyond the
     * residual (D-382). The club without elements is not a warning: it blocks the summary (D-373).
     *
     * @return list<array{kind: string, text: string}>
     */
    public static function warnings(DraftEvaluation $evaluation): array
    {
        $warnings = [];

        foreach ($evaluation->clubs as $club) {
            foreach ($club->errors as $field => $message) {
                if ($field === 'elements') {
                    continue;
                }

                $warnings[] = ['kind' => 'error', 'text' => $field === 'club'
                    ? $message
                    : Text::get('ui.proposals.summary.warnings.club_error', ['club' => $club->club->name, 'message' => $message])];
            }
        }

        foreach ($evaluation->clubs as $club) {
            $matches = $club->quote?->matches;

            if ($matches !== null && ! $matches->fromCalendar) {
                $warnings[] = ['kind' => 'info', 'text' => Text::get(
                    $matches->prorated ? 'ui.proposals.summary.warnings.standard_prorated' : 'ui.proposals.summary.warnings.standard',
                    ['club' => $club->club->name, 'matches' => (string) $matches->matches, 'standard' => (string) $matches->edition->standard_home_matches],
                )];
            }
        }

        if ($evaluation->campaign?->topMatchesStatus === MatchCount::TOP_NOT_AVAILABLE) {
            $warnings[] = ['kind' => 'info', 'text' => Text::get('ui.proposals.summary.warnings.top_not_available')];
        }

        return $warnings;
    }

    /**
     * Prices recalculated at the reopening of a draft (M06 RB-12, M03-CA6; ux-architettura §4.5): "da
     * € X a € Y" for every club whose price changed, with the reason, and for the list total.
     *
     * @return array{clubs: list<array{name: string, text: string}>, total: string}|null
     */
    public static function repricing(?DraftPriceChanges $changes): ?array
    {
        if ($changes === null) {
            return null;
        }

        return [
            'clubs' => array_map(fn (ClubPriceChange $club): array => [
                'name' => $club->club->name,
                'text' => Text::get('ui.proposals.reopened.club', [
                    'club' => $club->club->name,
                    'from' => Amounts::italian($club->saved),
                    'to' => Amounts::italian($club->current),
                    'reason' => Text::get(match (true) {
                        $club->listChanged && $club->matchesChanged => 'ui.proposals.reopened.reason_both',
                        $club->matchesChanged => 'ui.proposals.reopened.reason_matches',
                        default => 'ui.proposals.reopened.reason_list',
                    }),
                ]),
            ], $changes->clubs),
            'total' => Text::get('ui.proposals.reopened.total', [
                'from' => Amounts::italian($changes->savedListTotal),
                'to' => Amounts::italian($changes->currentListTotal),
            ]),
        ];
    }

    /**
     * Outcome of "Copia su altri club" for the configurator (M06 §5, M06-CA7; F4-05): the clubs that
     * received the configuration and, club by club, the options skipped with their reason; "Nessuna
     * modifica" when the targets already had the resulting configuration.
     *
     * @return array{changed: bool, title: string, copied: string|null, skipped: list<array{club: string, items: list<string>}>}
     */
    public static function copied(ClubsCopied $result): array
    {
        $copied = $result->copied !== [] ? Text::get('ui.proposals.copy.copied_on', ['clubs' => implode(', ', $result->copied)]) : null;

        return [
            'changed' => $result->changed,
            'title' => Text::get($result->changed ? 'ui.proposals.copy.result_title' : 'ui.proposals.copy.unchanged_title'),
            'copied' => $result->changed ? $copied : Text::get('ui.proposals.copy.unchanged'),
            'skipped' => $result->skipped,
        ];
    }

    /**
     * Outcome of "Duplica proposta" for the configurator of the copy (D-091, M06-CA8, M06 §9; F4-05):
     * the original, the prices recalculated on the current list and matches ("da € X a € Y") and the
     * clubs to correct.
     *
     * @return array{title: string, prices: array{clubs: list<array{name: string, text: string}>, total: string}|null, invalidClubs: string|null}
     */
    public static function duplicated(Proposal $original, ProposalDuplicated $result): array
    {
        return [
            'title' => Text::get('ui.proposals.duplicated.title', ['number' => (string) $original->number]),
            'prices' => self::repricing($result->priceChanges),
            'invalidClubs' => $result->invalidClubs !== []
                ? Text::get('ui.proposals.duplicated.invalid_clubs', ['clubs' => implode(', ', $result->invalidClubs)])
                : null,
        ];
    }

    /**
     * One draft in "Le mie proposte" (D-374).
     *
     * @return array<string, mixed>
     */
    public static function draftRow(Proposal $proposal, int $groupSize = 1): array
    {
        // DM-03b: an approved proposal shows its frozen version (F5-04: also while the admin changes it).
        $version = $proposal->shownVersion();

        return [
            'id' => $proposal->id,
            'number' => $proposal->number,
            // D-396: the variant is shown only in a group of more variants.
            'variant' => $groupSize > 1 ? $proposal->variant_letter : null,
            'groupSize' => $groupSize,
            'client' => $proposal->client?->company_name,
            'season' => $proposal->season?->code,
            'period' => $version?->starts_on !== null && $version->ends_on !== null
                ? Text::get('ui.proposals.mine.period', [
                    'from' => $version->starts_on->format('d/m/Y'),
                    'to' => $version->ends_on->format('d/m/Y'),
                ])
                : null,
            'listTotal' => Amounts::italian($version !== null ? $version->list_total : '0'),
            'updatedAt' => $proposal->updated_at->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i'),
            'clientId' => $proposal->client_id !== null ? (string) $proposal->client_id : '',
            // DM-03a: every status; drafts and rejected proposals open in the configurator, the
            // others in the detail of their group (D-411).
            'status' => $proposal->status->value,
            'statusLabel' => $proposal->status->label(),
            'statusTone' => ProposalGroupsPresenter::tone($proposal->status),
            'editable' => $proposal->isEditable(),
            'editUrl' => $proposal->isEditable() ? route('proposals.edit', $proposal) : null,
            'groupUrl' => $proposal->proposal_group_id !== null ? route('proposals.groups.show', $proposal->proposal_group_id) : null,
            'deleteUrl' => route('proposals.destroy', $proposal),
            'duplicateUrl' => route('proposals.duplicate', $proposal),
        ];
    }

    /**
     * The last rejection of a rejected proposal (D-099, D-412): when, by whom and why.
     *
     * @return array{at: string, by: string|null, reason: string|null}|null
     */
    public static function rejection(Proposal $proposal): ?array
    {
        if ($proposal->status !== ProposalStatus::Rejected || $proposal->decided_at === null) {
            return null;
        }

        $by = $proposal->decided_by !== null ? User::query()->find($proposal->decided_by) : null;

        return [
            'at' => $proposal->decided_at->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i'),
            'by' => $by !== null ? $by->first_name.' '.$by->last_name : null,
            'reason' => $proposal->last_rejection_reason,
        ];
    }

    public static function time(Carbon $moment): string
    {
        return $moment->copy()->setTimezone(self::TIMEZONE)->format('H:i');
    }
}
