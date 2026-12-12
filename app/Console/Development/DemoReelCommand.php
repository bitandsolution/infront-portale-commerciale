<?php

namespace App\Console\Development;

use App\Domain\Reels\Services\ReelGenerator;
use App\Domain\Reels\Services\ReelScriptBuilder;
use App\Models\Proposal;
use App\Support\Text;
use Illuminate\Console\Command;

/**
 * Reel of the approved proposal with the given number (prototype for the demo of 14/12/2026).
 */
class DemoReelCommand extends Command
{
    protected $signature = 'demo:reel {number : numero di una proposta del gruppo approvato}';

    protected $description = 'Genera il reel video di una proposta approvata (prototipo, solo sviluppo)';

    public function handle(ReelGenerator $generator): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error(Text::get('reel.console.only_local'));

            return self::FAILURE;
        }

        $number = (string) $this->argument('number');
        $proposal = Proposal::query()->where('number', (int) $number)->first();

        if ($proposal === null) {
            $this->error(Text::get('reel.console.not_found', ['number' => $number]));

            return self::FAILURE;
        }

        $group = $proposal->group;

        if ($group === null || app(ReelScriptBuilder::class)->variant($group) === null) {
            $this->error(Text::get('reel.console.not_approved', ['number' => $number]));

            return self::FAILURE;
        }

        $result = $generator->generate($group);
        $this->info(Text::get('reel.console.done', [
            'seconds' => number_format($result['seconds'], 1, ',', ''),
            'path' => $result['path'],
        ]));

        return self::SUCCESS;
    }
}
