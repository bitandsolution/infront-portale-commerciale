<?php

namespace App\Http\Controllers\Content;

use App\Domain\Content\Actions\UpdateLayoutTexts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\LayoutTextsRequest;
use App\Models\LayoutText;
use App\Models\User;
use App\Support\Content\LayoutTextsPresenter;
use App\Support\Navigation\LayoutProps;
use App\Support\Text;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page "Contenuti › Testi dei layout" (D-124, D-202, D-518; F7-01): admin and manager change the fixed
 * texts written in the documents (VAT note, note on the relegated teams, sentences of the KPI
 * layouts, "n.d."). Italian only. The new texts apply to the next generations and regenerations.
 */
class LayoutTextController extends Controller
{
    public function index(Request $request, LayoutTextsPresenter $presenter): Response
    {
        Gate::authorize('viewAny', LayoutText::class);

        return Inertia::render('Content/LayoutTexts/Index', [
            'layout' => LayoutProps::for($this->actor($request), 'content_layout_texts'),
            ...$presenter->page(),
        ]);
    }

    public function update(LayoutTextsRequest $request, UpdateLayoutTexts $update): RedirectResponse
    {
        Gate::authorize('update', LayoutText::class);

        $changed = $update->handle($request->bodies(), $this->actor($request));

        return back()->with('toast', Toast::success($changed === 0
            ? Text::get('content.toasts.nothing_changed')
            : Text::get('content.toasts.layout_texts_saved', ['count' => (string) $changed])));
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
