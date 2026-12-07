<?php

namespace App\Http\Controllers\Audit;

use App\Domain\Audit\Services\AuditSearch;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditPresenter;
use App\Support\Navigation\LayoutProps;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Audit page (M10 RB-A3, RB-A4; D-129, D-524): admin only (audit.view Gate on the route, route ×
 * role matrix, M10-CA4). Read only: there is no route that changes an event (RB-A1, M10-CA3).
 */
class AuditController extends Controller
{
    public function index(Request $request, AuditSearch $search, AuditPresenter $presenter): Response
    {
        /** @var User $user */
        $user = $request->user();
        ['filters' => $filters, 'values' => $values, 'errors' => $errors] = $presenter->filters($request);
        $page = $request->query(AuditSearch::PAGE_NAME);

        return Inertia::render('Audit/Index', [
            'layout' => LayoutProps::for($user, 'audit'),
            'filters' => $values,
            'filterErrors' => (object) $errors,
            // M10 §7: a period that ends before it starts lists nothing.
            'events' => $errors === []
                ? $presenter->page($search->search($filters, is_string($page) && ctype_digit($page) ? (int) $page : 1))
                : null,
            'options' => $presenter->options(),
            'filtered' => ! $filters->isEmpty(),
        ]);
    }
}
