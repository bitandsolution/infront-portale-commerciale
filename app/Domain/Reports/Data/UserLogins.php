<?php

namespace App\Domain\Reports\Data;

use Carbon\CarbonImmutable;

/**
 * Successful logins of a user in the period of R-07 (D-525), with the last one and its IP address.
 */
final readonly class UserLogins
{
    public function __construct(
        public int $userId,
        public string $userName,
        public int $count,
        public CarbonImmutable $lastAt,
        public ?string $lastIp,
    ) {}
}
