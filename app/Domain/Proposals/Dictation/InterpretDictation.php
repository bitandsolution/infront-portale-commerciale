<?php

namespace App\Domain\Proposals\Dictation;

use App\Domain\Sports\Services\CurrentSeason;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dictation of a new proposal (demo prototype): Claude when the API key is set, otherwise (or when
 * the API fails) the simulated interpreter; the answer is checked by DictationResolver. Nothing is
 * written: the draft is created only by ApplyDictation, after the agent has seen the result.
 */
final class InterpretDictation
{
    public function __construct(private readonly DictationResolver $resolver) {}

    public function handle(User $agent, string $text): DictationResult
    {
        $catalog = DictationCatalog::for($agent);
        $today = Carbon::now(CurrentSeason::TIMEZONE)->toDateString();
        $simulated = new SimulatedInterpreter;
        $interpreter = $this->claude() ?? $simulated;

        try {
            $raw = $interpreter->interpret($text, $catalog, $today);
        } catch (Throwable $exception) {
            // Demo: never a dead end. No personal data in the log, only the kind of failure.
            Log::warning('Dictation: Claude unavailable, simulated interpreter used.', ['exception' => $exception::class]);
            $interpreter = $simulated;
            $raw = $simulated->interpret($text, $catalog, $today);
        }

        return $this->resolver->resolve($text, $interpreter->name(), $raw, $catalog);
    }

    private function claude(): ?ClaudeInterpreter
    {
        $key = config('dictation.api_key');

        if (! is_string($key) || $key === '') {
            return null;
        }

        return new ClaudeInterpreter(
            apiKey: $key,
            model: (string) config('dictation.model'),
            effort: (string) config('dictation.effort'),
            timeout: (int) config('dictation.timeout'),
        );
    }
}
