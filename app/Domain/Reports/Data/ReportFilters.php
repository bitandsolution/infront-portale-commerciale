<?php

namespace App\Domain\Reports\Data;

use App\Enums\ProposalStatus;
use App\Enums\ReportDateBasis;
use App\Models\Season;
use Carbon\CarbonImmutable;

/**
 * Common filters of the reports on the proposals (M10 §5, D-522): the season of the proposal (the
 * one of the top bar), an optional period on the creation or the approval date (days in
 * Europe/Rome), club, agent, status of the group, and whether the cancelled proposals are shown
 * (RB-R3). The agent of the dashboard (R-06) always has agentId set to himself (D-011).
 */
final readonly class ReportFilters
{
    public function __construct(
        public Season $season,
        public ReportDateBasis $dateBasis = ReportDateBasis::Created,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?int $clubId = null,
        public ?int $agentId = null,
        public ?ProposalStatus $status = null,
        public bool $withCancelled = false,
    ) {}
}
