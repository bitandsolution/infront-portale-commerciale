<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Inventory\Exceptions\InventoryActionNotAllowed;
use App\Domain\Sports\Services\CurrentSeason;
use App\Enums\Ability;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Navigation\LayoutProps;
use App\Support\Reports\InventoryReportPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page "Report › Occupazione magazzino" (R-04; M10 §5; D-134, D-523): admin and manager (Gate
 * reports.view on the route, route × role matrix), read only, on the season of the top bar. With an
 * availability method other than the seasonal one the page shows the refusal (D-293).
 */
class InventoryReportController extends Controller
{
    public function index(Request $request, CurrentSeason $currentSeason, InventoryReportPresenter $presenter): Response
    {
        /** @var User $user */
        $user = $request->user();
        $season = $currentSeason->get();
        $report = null;
        $error = null;

        if ($season !== null) {
            try {
                $report = $presenter->page($season);
            } catch (InventoryActionNotAllowed $refused) {
                $error = $refused->getMessage();
            }
        }

        return Inertia::render('Reports/Inventory', [
            'layout' => LayoutProps::for($user, 'reports_inventory'),
            'season' => $season?->code,
            'report' => $report,
            'error' => $error,
            'availabilityUrl' => $user->can(Ability::InventoryView->value) ? route('pages.inventory_availability') : null,
        ]);
    }
}
