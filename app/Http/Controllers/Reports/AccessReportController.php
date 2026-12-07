<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Navigation\LayoutProps;
use App\Support\Reports\AccessReportPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page "Report › Accessi" (R-07; M10 §5, FL-02; D-129, D-525): admin only (Gate audit.view on the
 * route, route × role matrix), read only, not tied to the season of the top bar.
 */
class AccessReportController extends Controller
{
    public function index(Request $request, AccessReportPresenter $presenter): Response
    {
        /** @var User $user */
        $user = $request->user();
        $page = $presenter->page($request);

        return Inertia::render('Reports/Access', [
            'layout' => LayoutProps::for($user, 'reports_access'),
            'filters' => $page['filters'],
            'filterErrors' => (object) $page['errors'],
            'report' => $page['report'],
        ]);
    }
}
