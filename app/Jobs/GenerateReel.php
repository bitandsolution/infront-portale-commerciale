<?php

namespace App\Jobs;

use App\Domain\Reels\Services\ReelGenerator;
use App\Models\ProposalGroup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Reel of an approved group (prototype), on the queue of the documents: one try, a few minutes at most.
 */
class GenerateReel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $groupId)
    {
        $this->onQueue('documents');
    }

    public function handle(ReelGenerator $generator): void
    {
        $group = ProposalGroup::query()->find($this->groupId);

        if ($group !== null) {
            $generator->generate($group);
        }
    }
}
