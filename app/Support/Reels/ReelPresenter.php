<?php

namespace App\Support\Reels;

use App\Domain\Reels\Services\ReelScriptBuilder;
use App\Domain\Reels\Services\ReelStore;
use App\Models\ProposalGroup;

/**
 * Panel "Reel della proposta" of the detail of an approved group (prototype, only with REEL_ENABLED):
 * status of the reel of the frozen version shown, the URLs and its own texts (lang/it/reel.php).
 *
 * @phpstan-type ReelPanel array{status: ?string, pending: bool, generateUrl: string, videoUrl: ?string, downloadUrl: ?string, texts: array<string, string>}
 */
final class ReelPresenter
{
    public function __construct(
        private readonly ReelScriptBuilder $scripts,
        private readonly ReelStore $store,
    ) {}

    /**
     * @return ReelPanel|null
     */
    public function forGroup(ProposalGroup $group): ?array
    {
        if (config('reel.enabled') !== true) {
            return null;
        }

        $version = $this->scripts->variant($group)?->current_version_id;

        if ($version === null) {
            return null;
        }

        $status = $this->store->status($group->id, (int) $version);
        $ready = $status === ReelStore::READY;
        /** @var array<string, string> $texts */
        $texts = trans('reel.panel');

        return [
            'status' => $status,
            'pending' => in_array($status, [ReelStore::QUEUED, ReelStore::RENDERING], true),
            'generateUrl' => route('proposals.groups.reel.store', $group),
            'videoUrl' => $ready ? route('proposals.groups.reel.show', ['group' => $group, 'v' => $version]) : null,
            'downloadUrl' => $ready ? route('proposals.groups.reel.show', ['group' => $group, 'v' => $version, 'scarica' => 1]) : null,
            'texts' => $texts,
        ];
    }
}
