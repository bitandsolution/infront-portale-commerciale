<?php

namespace App\Domain\Notifications\Data;

/**
 * One group of proposals in a section of the daily digest (D-543): number of its variant A, client,
 * agent, a short note (when it was sent, created, approved or failed) and the link to its detail.
 * Never an amount (D-478).
 */
final readonly class DigestRow
{
    public function __construct(
        public int $groupId,
        public int $number,
        public string $client,
        public string $agent,
        public string $note,
        public string $url,
    ) {}
}
