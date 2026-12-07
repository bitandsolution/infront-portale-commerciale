<?php

namespace App\Support\Reports;

use App\Domain\Reports\Data\DashboardAlert;
use App\Domain\Reports\Data\ReportFilters;
use App\Domain\Reports\Services\DashboardAlerts;
use App\Domain\Reports\Services\ProposalFacts;
use App\Domain\Reports\Services\ProposalReports;
use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\Season;
use App\Models\User;
use App\Support\Proposals\ProposalGroupsPresenter;
use App\Support\Proposals\ProposalsPresenter;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data of the dashboard by role (D-161, D-526) on the season of the top bar.
 *
 * - Agent, R-06: the tiles of R-01 on the own proposals only, the last 5 proposals changed and the
 *   button "Nuova proposta".
 * - Admin and manager: the tiles of R-01, the first 5 groups "Da approvare" (the oldest first) with
 *   their number, and the warnings with the link to the page that solves them.
 */
final class DashboardPresenter
{
    public const RECENT = 5;

    public const PENDING = 5;

    public function __construct(
        private readonly ProposalFacts $facts,
        private readonly ProposalReports $reports,
        private readonly ProposalGroupsPresenter $groups,
        private readonly DashboardAlerts $alerts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function agent(User $agent, Season $season): array
    {
        $filters = new ReportFilters($season, agentId: $agent->id);
        $recent = Proposal::query()
            ->visibleTo($agent)
            ->where('agent_id', $agent->id)
            ->where('season_id', $season->id)
            ->with(['client', 'season', 'workingVersion', 'currentVersion'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(self::RECENT)
            ->get();

        return [
            'summary' => ProposalReportsPresenter::summaryData($this->reports->summary($this->facts->for($filters)), $filters),
            'recent' => array_values($recent->map(fn (Proposal $proposal): array => ProposalsPresenter::draftRow($proposal))->all()),
            'mineUrl' => route('pages.proposals_mine'),
            'newUrl' => route('pages.proposals_new'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function backOffice(Season $season): array
    {
        $filters = new ReportFilters($season);
        $pending = ProposalGroup::query()
            ->whereHas('proposals', fn (Builder $query) => $query->where('status', ProposalStatus::Submitted->value))
            ->whereDoesntHave('proposals', fn (Builder $query) => $query->where('status', '<>', ProposalStatus::Submitted->value))
            ->with(['client', 'agent', 'proposals.workingVersion.clubs', 'proposals.season'])
            ->get()
            ->sortBy(fn (ProposalGroup $group): string => (string) $group->proposals->max('submitted_at'))
            ->values();

        return [
            'summary' => ProposalReportsPresenter::summaryData($this->reports->summary($this->facts->for($filters)), $filters),
            'pending' => $this->groups->queue($pending->take(self::PENDING)),
            'pendingCount' => $pending->count(),
            'pendingUrl' => route('pages.proposals_pending'),
            'reportUrl' => route('pages.reports_proposals'),
            'alerts' => array_map(fn (DashboardAlert $alert): array => [
                'kind' => $alert->kind,
                'message' => Text::get('ui.dashboard.alerts.'.$alert->kind.($alert->count === 1 ? '_one' : ''), ['count' => (string) $alert->count]),
                'url' => match ($alert->kind) {
                    DashboardAlert::NEGATIVE_RESIDUALS => route('pages.reports_inventory'),
                    DashboardAlert::MISSING_KPIS, DashboardAlert::STALE_KPIS => route('pages.content_kpi'),
                    DashboardAlert::MISSING_SLIDES => route('pages.content_slides'),
                    default => $alert->groupId !== null
                        ? route('proposals.groups.show', $alert->groupId)
                        : route('pages.proposals_all', ['stato' => ProposalStatus::Approved->value]),
                },
            ], $this->alerts->forSeason($season)),
        ];
    }
}
