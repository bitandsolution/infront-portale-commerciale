<?php

namespace App\Http\Controllers\Reels;

use App\Domain\Reels\Services\ReelScriptBuilder;
use App\Domain\Reels\Services\ReelStore;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateReel;
use App\Models\ProposalGroup;
use App\Support\Text;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Reel of an approved group (prototype for the demo of 14/12/2026, routes only with REEL_ENABLED):
 * whoever sees the group asks for it on the queue of the documents and watches or downloads it.
 */
class ProposalReelController extends Controller
{
    public function store(ProposalGroup $group, ReelScriptBuilder $scripts, ReelStore $store): RedirectResponse
    {
        Gate::authorize('view', $group);
        $version = $scripts->variant($group)?->current_version_id;
        abort_if($version === null, 404);

        $status = $store->status($group->id, (int) $version);

        if (! in_array($status, [ReelStore::QUEUED, ReelStore::RENDERING], true)) {
            @unlink($store->videoPath($group->id, (int) $version));
            $store->mark($group->id, (int) $version, ReelStore::QUEUED);
            GenerateReel::dispatch($group->id);
        }

        return back()->with('toast', Toast::success(Text::get('reel.panel.requested')));
    }

    public function show(ProposalGroup $group, ReelScriptBuilder $scripts, ReelStore $store): BinaryFileResponse
    {
        Gate::authorize('view', $group);
        $proposal = $scripts->variant($group);
        abort_if($proposal === null || $proposal->current_version_id === null, 404);

        $path = $store->videoPath($group->id, (int) $proposal->current_version_id);
        abort_unless(is_file($path), 404);

        $name = sprintf('reel-proposta-%d.mp4', (int) $proposal->number);

        return response()->file($path, [
            'Content-Type' => 'video/mp4',
            'Content-Disposition' => (request()->boolean('scarica') ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'private, max-age=0',
        ]);
    }
}
