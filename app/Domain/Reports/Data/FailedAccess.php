<?php

namespace App\Domain\Reports\Data;

use Carbon\CarbonImmutable;

/**
 * Failed accesses of one attempted e-mail in the period of R-07 (D-525): failed logins (wrong
 * password, unknown e-mail, not activated, deactivated, during a lock) and wrong second-factor
 * codes, plus the locks they caused; userId when the e-mail is of a user of the portal.
 */
final readonly class FailedAccess
{
    public function __construct(
        public string $email,
        public ?int $userId,
        public int $attempts,
        public int $lockouts,
        public CarbonImmutable $lastAt,
        public ?string $lastIp,
    ) {}
}
