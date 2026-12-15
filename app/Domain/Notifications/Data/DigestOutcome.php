<?php

namespace App\Domain\Notifications\Data;

use App\Models\User;

/**
 * What the daily digest did for one recipient (notifications:daily-digest): sent, already sent
 * today, or nothing to report (D-542).
 */
final readonly class DigestOutcome
{
    public const SENT = 'sent';

    public const ALREADY_SENT = 'already_sent';

    public const EMPTY = 'empty';

    /**
     * @param  list<DigestSection>  $sections
     */
    public function __construct(
        public User $recipient,
        public string $result,
        public array $sections,
    ) {}
}
