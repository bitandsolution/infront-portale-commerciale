<?php

namespace App\Http\Controllers\Content;

use App\Domain\Content\Actions\CreateSlide;
use App\Domain\Content\Actions\UpdateSlide;
use App\Domain\Content\Data\LayoutOptions;
use App\Domain\Content\Exceptions\ContentActionNotAllowed;
use App\Domain\Content\Services\ContentCompleteness;
use App\Domain\Documents\Contracts\RendersPdf;
use App\Domain\Sports\Services\CurrentSeason;
use App\Enums\SeasonStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\SlidePreviewRequest;
use App\Http\Requests\Content\SlideRequest;
use App\Models\Club;
use App\Models\Season;
use App\Models\Slide;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Content\CompletenessPresenter;
use App\Support\Content\ContentPresenter;
use App\Support\Content\LayoutPreview;
use App\Support\Navigation\LayoutProps;
use App\Support\Text;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * "Contenuti › Libreria slide" (M08 F-01…F-03; D-109, D-402…D-406): admin and manager. The slides of
 * the season of the top bar (D-317), filtered in the browser; new slide and change of a slide, with
 * deactivation instead of deletion (C4). A closed season is read only.
 */
class SlideController extends Controller
{
    public function index(Request $request, CurrentSeason $currentSeason, ContentPresenter $presenter, ContentCompleteness $completeness): Response
    {
        Gate::authorize('viewAny', Slide::class);

        $season = $currentSeason->get();
        $slides = $season === null ? collect() : Slide::query()
            ->with(['section', 'club', 'conditions'])
            ->where('season_id', $season->id)
            ->get();

        return Inertia::render('Content/Slides/Index', [
            'layout' => LayoutProps::for($this->actor($request), 'content_slides'),
            'season' => $season !== null ? ContentPresenter::season($season) : null,
            'slides' => $presenter->rows($slides),
            'clubs' => $slides->pluck('club')->filter()->unique('id')->sortBy('short_name')
                ->map(fn (Club $club): array => ['value' => (string) $club->id, 'label' => $club->short_name])
                ->values()
                ->all(),
            'createUrl' => $season !== null && $season->status !== SeasonStatus::Closed ? route('content.slides.create') : null,
            // F6-04 (M08 F-09; D-504…D-508): what the season still lacks.
            'completeness' => $season !== null ? CompletenessPresenter::panel($completeness->forSeason($season)) : null,
        ]);
    }

    public function create(Request $request, CurrentSeason $currentSeason, ContentPresenter $presenter): Response
    {
        Gate::authorize('create', Slide::class);

        $season = $this->writableSeason($currentSeason->get());

        return Inertia::render('Content/Slides/Form', [
            'layout' => LayoutProps::for($this->actor($request), 'content_slides'),
            'season' => ContentPresenter::season($season),
            'slide' => null,
            'options' => $presenter->options($season),
            'saveUrl' => route('content.slides.store'),
            'previewUrl' => null,
            'indexUrl' => route('pages.content_slides'),
        ]);
    }

    public function store(SlideRequest $request, CreateSlide $createSlide): RedirectResponse
    {
        $season = $this->writableSeason($request->season());
        $slide = $createSlide->handle($season, $request->slideData(), $request->slideImage(), $this->actor($request));

        return redirect()->route('pages.content_slides')->with('toast', Toast::success(
            Text::get('content.toasts.slide_created', ['slide' => $slide->title]),
        ));
    }

    public function edit(Request $request, Slide $slide, ContentPresenter $presenter): Response
    {
        Gate::authorize('update', $slide);

        $slide->load('conditions');
        $season = Season::query()->findOrFail($slide->season_id);

        return Inertia::render('Content/Slides/Form', [
            'layout' => LayoutProps::for($this->actor($request), 'content_slides'),
            'season' => ContentPresenter::season($season),
            'slide' => ContentPresenter::form($slide),
            'options' => $presenter->options($season),
            'saveUrl' => route('content.slides.update', $slide),
            // F6-05 (D-512): preview of the options of the layout, for a slide with its image.
            'previewUrl' => LayoutOptions::hasOptions($slide->layout_code) && $slide->image_file_id !== null
                ? route('content.slides.preview', $slide)
                : null,
            'indexUrl' => route('pages.content_slides'),
        ]);
    }

    public function update(SlideRequest $request, Slide $slide, UpdateSlide $updateSlide): RedirectResponse
    {
        $changed = $updateSlide->handle($slide, $request->slideData(), $request->slideImage(), $this->actor($request));

        return back()->with('toast', Toast::success($changed
            ? Text::get('content.toasts.slide_updated', ['slide' => $slide->refresh()->title])
            : Text::get('content.toasts.nothing_changed')));
    }

    /**
     * PNG of the slide with sample data and the options of the form, not yet saved (D-512): only for
     * the layouts with options and a slide with its image.
     */
    public function preview(SlidePreviewRequest $request, Slide $slide, RendersPdf $pipeline): HttpResponse
    {
        $image = $slide->image_file_id !== null ? StoredFile::query()->find($slide->image_file_id) : null;
        $backgroundPath = $image !== null ? Storage::disk($image->disk)->path($image->path) : null;

        if (! LayoutOptions::hasOptions($slide->layout_code) || $backgroundPath === null || ! is_file($backgroundPath)) {
            abort(HttpResponse::HTTP_NOT_FOUND);
        }

        $folder = storage_path('framework/slide-previews/'.Str::ulid());
        File::ensureDirectoryExists($folder, 0700);
        $output = $folder.'/anteprima.png';

        try {
            $page = LayoutPreview::page($slide, $request->layoutOptions(), $backgroundPath, $folder)
                ?? abort(HttpResponse::HTTP_NOT_FOUND);
            $pipeline->screenshot($page, $output);
            $png = (string) file_get_contents($output);
        } finally {
            File::deleteDirectory($folder);
        }

        return response($png, HttpResponse::HTTP_OK, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function writableSeason(?Season $season): Season
    {
        if ($season === null) {
            throw ContentActionNotAllowed::noSeason();
        }

        if ($season->status === SeasonStatus::Closed) {
            throw ContentActionNotAllowed::seasonClosed($season->code);
        }

        return $season;
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
