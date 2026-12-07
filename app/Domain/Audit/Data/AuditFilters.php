<?php

namespace App\Domain\Audit\Data;

use App\Enums\AuditAction;
use App\Enums\AuditArea;
use Carbon\CarbonImmutable;

/**
 * Filters of the audit page (M10 RB-A3, D-524): period by day in Europe/Rome, author, area, action,
 * object (type and optional identifier) and the group of variants of a proposal (RB-A4). Every
 * filter is optional; with none, every event is listed.
 */
final readonly class AuditFilters
{
    public function __construct(
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?int $userId = null,
        public bool $system = false,
        public ?AuditArea $area = null,
        public ?AuditAction $action = null,
        public ?string $objectType = null,
        public ?int $objectId = null,
        public ?int $groupId = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this == new self;
    }
}
