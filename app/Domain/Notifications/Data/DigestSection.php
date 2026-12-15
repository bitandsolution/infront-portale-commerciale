<?php

namespace App\Domain\Notifications\Data;

/**
 * A section of the daily digest (D-543): its key (lang/it/mail.php, digest.sections), the first
 * DailyDigest::ROWS_PER_SECTION groups and how many more there are.
 */
final readonly class DigestSection
{
    public const SPECIAL_REQUESTS = 'special_requests';

    public const PENDING = 'pending';

    public const DRAFTS = 'drafts';

    public const AWAITING_CHOICE = 'awaiting_choice';

    public const FAILED_DOCUMENTS = 'failed_documents';

    /**
     * @param  list<DigestRow>  $rows
     */
    public function __construct(
        public string $key,
        public array $rows,
        public int $more,
    ) {}

    public function total(): int
    {
        return count($this->rows) + $this->more;
    }
}
