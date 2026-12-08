<?php

namespace App\Domain\Users\Data;

/**
 * One row of the CSV of the users (D-229, D-529), as written in the file: the checks are made by
 * ImportUsers. $line is the line of the file (the header is line 1), used in the report.
 */
final readonly class UserImportRow
{
    public function __construct(
        public int $line,
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $role,
        public string $phone = '',
    ) {}
}
