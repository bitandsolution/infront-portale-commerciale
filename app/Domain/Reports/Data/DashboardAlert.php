<?php

namespace App\Domain\Reports\Data;

/**
 * One warning of the dashboard of admin and manager (D-526): its kind, how many things it counts
 * (clubs, resources, documents) and, for the failed documents, the group to open when there is
 * only one.
 */
final readonly class DashboardAlert
{
    public const NEGATIVE_RESIDUALS = 'negative_residuals';

    public const MISSING_KPIS = 'missing_kpis';

    public const STALE_KPIS = 'stale_kpis';

    public const MISSING_SLIDES = 'missing_slides';

    public const FAILED_DOCUMENTS = 'failed_documents';

    public function __construct(
        public string $kind,
        public int $count,
        public ?int $groupId = null,
    ) {}
}
