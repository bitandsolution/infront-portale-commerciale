<?php

namespace App\Domain\Reports\Data;

/**
 * One row of R-02 Proposte per agente (M10 §5, D-522): groups of the agent, those waiting for
 * approval, approved (also waiting for the client's choice) and rejected, the sold value and the
 * approval rate by group.
 */
final readonly class AgentReportRow
{
    public function __construct(
        public int $agentId,
        public int $total,
        public int $drafts,
        public int $submitted,
        public int $approved,
        public int $rejected,
        public int $cancelled,
        public string $soldFinal,
        public ?string $approvalRate,
    ) {}
}
