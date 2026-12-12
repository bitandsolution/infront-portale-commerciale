<?php

namespace App\Domain\Reels\Services;

use App\Models\ProposalGroup;
use RuntimeException;
use Throwable;

/**
 * Generates the reel of an approved group (prototype): script from the frozen version, render with
 * Chromium and ffmpeg, status kept by ReelStore. Used by the queued job and by `demo:reel`.
 */
final class ReelGenerator
{
    public function __construct(
        private readonly ReelScriptBuilder $scripts,
        private readonly ReelRenderer $renderer,
        private readonly ReelStore $store,
    ) {}

    /**
     * @return array{path: string, seconds: float}
     */
    public function generate(ProposalGroup $group): array
    {
        $script = $this->scripts->forGroup($group);

        if ($script === null) {
            throw new RuntimeException('The group has no approved variant.');
        }

        $this->store->mark($script->groupId, $script->versionId, ReelStore::RENDERING);
        $path = $this->store->pathFor($script);
        $temporary = $path.'.part.mp4';

        try {
            $seconds = $this->renderer->render($script, $temporary);
            rename($temporary, $path);
        } catch (Throwable $exception) {
            @unlink($temporary);
            $this->store->mark($script->groupId, $script->versionId, ReelStore::FAILED);

            throw $exception;
        }

        return ['path' => $path, 'seconds' => $seconds];
    }
}
