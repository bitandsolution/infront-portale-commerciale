<?php

namespace App\Http\Controllers;

use App\Domain\Sports\Services\CurrentSeason;
use App\Enums\Ability;
use App\Models\User;
use App\Support\Navigation\LayoutProps;
use App\Support\Reports\DashboardPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page "Dashboard" (D-161, D-526): every role (Gate dashboard on the route); the agent sees the
 * cockpit R-06 of the own proposals, admin and manager the proposals of everybody, the queue
 * "Da approvare" and the warnings. On the season of the top bar; without a season, an empty state.
 */
class DashboardController extends Controller
{
    public function index(Request $request, CurrentSeason $currentSeason, DashboardPresenter $presenter): Response
    {
        /** @var User $user */
        $user = $request->user();
        $season = $currentSeason->get();
        $personal = Ability::PersonalDashboard->allows($user->role);
        $data = null;

        if ($season !== null) {
            $data = $personal ? $presenter->agent($user, $season) : $presenter->backOffice($season);
        }

        return Inertia::render('Dashboard', [
            'layout' => LayoutProps::for($user, 'dashboard'),
            'season' => $season?->code,
            'personal' => $personal,
            'dashboard' => $data,
        ]);
    }
}
