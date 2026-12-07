<?php

namespace App\Support\Reports;

use App\Domain\Reports\Data\AgentReportRow;
use App\Domain\Reports\Data\ProposalsSummary;
use App\Domain\Reports\Data\ReportFilters;
use App\Domain\Reports\Services\ProposalFacts;
use App\Domain\Reports\Services\ProposalReports;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Models\User;
use App\Support\Amounts;

/**
 * Data of the pages "Report › Dashboard proposte" (R-01) and "Report › Proposte per agente" (R-02),
 * also used by the dashboards (F8-06). Amounts in Italian notation ("1.234,56"), percentages with a
 * comma ("12,5"); nothing is computed in the browser.
 */
final class ProposalReportsPresenter
{
    public function __construct(
        private readonly ProposalFacts $facts,
        private readonly ProposalReports $reports,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(ReportFilters $filters): array
    {
        return self::summaryData($this->reports->summary($this->facts->for($filters)), $filters);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function agents(ReportFilters $filters): array
    {
        $facts = $this->facts->for($filters);
        // Active agents without proposals are listed too, unless the report is filtered on
        // something that they cannot match.
        $unfiltered = $filters->clubId === null && $filters->status === null && $filters->from === null && $filters->to === null;
        $active = $unfiltered
            ? User::query()->where('role', Role::Agent->value)->where('is_active', true)
                ->when($filters->agentId !== null, fn ($query) => $query->whereKey($filters->agentId))
                ->pluck('id')->all()
            : [];
        $rows = $this->reports->byAgent($facts, array_values(array_map('intval', $active)));
        $agents = User::query()->whereIn('id', array_map(fn (AgentReportRow $row): int => $row->agentId, $rows))->get()->keyBy('id');

        return array_map(function (AgentReportRow $row) use ($agents, $filters): array {
            $agent = $agents->get($row->agentId);

            return [
                'id' => $row->agentId,
                'name' => $agent instanceof User ? $agent->fullName() : '—',
                'active' => $agent instanceof User && $agent->is_active,
                'total' => $row->total,
                'drafts' => $row->drafts,
                'submitted' => $row->submitted,
                'approved' => $row->approved,
                'rejected' => $row->rejected,
                'cancelled' => $filters->withCancelled ? $row->cancelled : null,
                'sold' => Amounts::italian($row->soldFinal),
                'approvalRate' => self::percent($row->approvalRate),
                'url' => route('pages.reports_proposals', ['agente' => $row->agentId, 'data' => $filters->dateBasis->value]),
            ];
        }, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    public static function summaryData(ProposalsSummary $summary, ReportFilters $filters): array
    {
        return [
            'total' => $summary->total,
            'counts' => array_map(fn (ProposalStatus $status): array => [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => $summary->counts[$status->value] ?? 0,
            ], array_values(array_filter(
                ProposalReports::STATUSES,
                fn (ProposalStatus $status): bool => $status !== ProposalStatus::Cancelled || $filters->withCancelled || $filters->status === ProposalStatus::Cancelled,
            ))),
            'sold' => [
                'count' => $summary->soldCount,
                'list' => Amounts::italian($summary->soldList),
                'final' => Amounts::italian($summary->soldFinal),
                'discount' => self::percent($summary->averageDiscount),
            ],
            'awaitingChoice' => [
                'count' => $summary->awaitingChoiceCount,
                'max' => Amounts::italian($summary->awaitingChoiceMax),
            ],
            'approvalRate' => self::percent($summary->approvalRate),
            'cancelled' => $filters->withCancelled || $filters->status === ProposalStatus::Cancelled ? [
                'count' => $summary->cancelledCount,
                'final' => Amounts::italian($summary->cancelledFinal),
            ] : null,
        ];
    }

    private static function percent(?string $value): ?string
    {
        return $value === null ? null : str_replace('.', ',', $value);
    }
}
