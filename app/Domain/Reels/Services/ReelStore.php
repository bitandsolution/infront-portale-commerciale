<?php

namespace App\Domain\Reels\Services;

use App\Domain\Reels\Data\ReelScript;
use Illuminate\Support\Facades\File;

/**
 * Where the reel of a frozen version lives (prototype, outside stored_files): one MP4 per group and
 * version, with a small status file (queued, rendering, ready, failed). A new version means a new reel.
 */
final class ReelStore
{
    public const QUEUED = 'queued';

    public const RENDERING = 'rendering';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public function videoPath(int $groupId, int $versionId): string
    {
        return $this->folder().sprintf('/group-%d-v%d.mp4', $groupId, $versionId);
    }

    public function pathFor(ReelScript $script): string
    {
        return $this->videoPath($script->groupId, $script->versionId);
    }

    /** queued, rendering, ready or failed; null when the reel was never requested. */
    public function status(int $groupId, int $versionId): ?string
    {
        if (is_file($this->videoPath($groupId, $versionId))) {
            return self::READY;
        }

        $file = $this->statusPath($groupId, $versionId);

        if (! is_file($file)) {
            return null;
        }

        $status = json_decode((string) file_get_contents($file), true);

        return is_array($status) && is_string($status['status'] ?? null) ? $status['status'] : null;
    }

    public function mark(int $groupId, int $versionId, string $status): void
    {
        File::ensureDirectoryExists($this->folder());
        file_put_contents($this->statusPath($groupId, $versionId), (string) json_encode([
            'status' => $status,
            'at' => now()->toIso8601String(),
        ]));
    }

    private function statusPath(int $groupId, int $versionId): string
    {
        return $this->folder().sprintf('/group-%d-v%d.json', $groupId, $versionId);
    }

    private function folder(): string
    {
        $path = config('reel.output_path');

        return is_string($path) && $path !== '' ? rtrim($path, '/') : storage_path('app/private/reels');
    }
}
