<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\Data\ReportFilters;
use App\Domain\Sports\Services\CurrentSeason;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Navigation\LayoutProps;
use App\Support\Reports\ProposalReportsPresenter;
use App\Support\Reports\ReportFiltersInput;
use App\Support\Reports\SalesReportsPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pages "Report › Dashboard proposte" (R-01), "Proposte per agente" (R-02), "Proposte per club"
 * (R-03) and "Clienti per settore" (R-05) (M10 §5; D-130, D-134, D-522): admin and manager (Gate reports.view on the routes, route × role matrix),
 * read only, on the season of the top bar with the common filters in the address.
 */
class ProposalReportController extends Controller
{
    public function proposals(Request $request, CurrentSeason $currentSeason, ReportFiltersInput $input, ProposalReportsPresenter $presenter): Response
    {
        return $this->render($request, 'reports_proposals', 'Reports/Proposals', $currentSeason, $input,
            fn ($filters): array => ['summary' => $presenter->summary($filters)]);
    }

    public function agents(Request $request, CurrentSeason $currentSeason, ReportFiltersInput $input, ProposalReportsPresenter $presenter): Response
    {
        return $this->render($request, 'reports_agents', 'Reports/Agents', $currentSeason, $input,
            fn ($filters): array => ['agents' => $presenter->agents($filters)]);
    }

    public function clubs(Request $request, CurrentSeason $currentSeason, ReportFiltersInput $input, SalesReportsPresenter $presenter): Response
    {
        return $this->render($request, 'reports_clubs', 'Reports/Clubs', $currentSeason, $input,
            fn ($filters): array => ['clubs' => $presenter->clubs($filters)]);
    }

    public function sectors(Request $request, CurrentSeason $currentSeason, ReportFiltersInput $input, SalesReportsPresenter $presenter): Response
    {
        return $this->render($request, 'reports_sectors', 'Reports/Sectors', $currentSeason, $input,
            fn ($filters): array => ['sectors' => $presenter->sectors($filters)]);
    }

    /**
     * @param  callable(ReportFilters): array<string, mixed>  $data
     */
    private function render(Request $request, string $page, string $component, CurrentSeason $currentSeason, ReportFiltersInput $input, callable $data): Response
    {
        /** @var User $user */
        $user = $request->user();
        $season = $currentSeason->get();
        $props = ['layout' => LayoutProps::for($user, $page), 'season' => null];

        if ($season !== null) {
            ['filters' => $filters, 'values' => $values, 'errors' => $errors] = $input->read($request, $season);
            $props['season'] = $season->code;
            $props['filters'] = $values;
            $props['filterErrors'] = (object) $errors;
            $props['options'] = $input->options($season);
            $props['report'] = $errors === [] ? $data($filters) : null;
        }

        return Inertia::render($component, $props);
    }
}
