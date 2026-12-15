<?php

namespace App\Domain\Proposals\Dictation;

/**
 * Translates the dictated text into the raw choices of the configurator (demo prototype):
 * client_id, starts_on, ends_on, clubs (club_id, tier, led_format, led_seconds, seats of variant)
 * and not_understood. DictationResolver checks every value against the catalog afterwards.
 */
interface DictationInterpreter
{
    /** "claude" or "simulated", shown on the page. */
    public function name(): string;

    /**
     * @return array<string, mixed>
     */
    public function interpret(string $text, DictationCatalog $catalog, string $today): array;
}
