<?php

namespace App\Domain\Users\Data;

/**
 * Result of the import of the users (D-529): users created, e-mails already in the portal (left
 * as they are) and rows not imported with the reason, as lines ready for the console.
 */
final readonly class UserImportReport
{
    /**
     * @param  list<string>  $created
     * @param  list<string>  $existing
     * @param  list<string>  $anomalies
     */
    public function __construct(
        public array $created,
        public array $existing,
        public array $anomalies,
    ) {}
}
