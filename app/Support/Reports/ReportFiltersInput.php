<?php

namespace App\Support\Reports;

use App\Domain\Reports\Data\ReportFilters;
use App\Enums\ProposalStatus;
use App\Enums\ReportDateBasis;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Season;
use App\Models\User;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Common filters of the report pages (M10 §5 "Filtri comuni", §7; D-522), read from the address:
 * dal, al (YYYY-MM-DD, Europe/Rome), data (creazione | approvazione), club, agente, stato,
 * annullate (1). The season is the one of the top bar. A value that is not valid is ignored; a
 * period that ends before it starts is an error and the report shows nothing.
 */
final class ReportFiltersInput
{
    public const TIMEZONE = 'Europe/Rome';

    /** Names of the parameters of the address. */
    public const PARAMETERS = ['dal', 'al', 'data', 'club', 'agente', 'stato', 'annullate'];

    /**
     * @return array{filters: ReportFilters, values: array<string, string>, errors: array<string, string>}
     */
    public function read(Request $request, Season $season, ?User $onlyAgent = null): array
    {
        $values = [];

        foreach (self::PARAMETERS as $name) {
            $value = $request->query($name);
            $values[$name] = is_string($value) ? trim($value) : '';
        }

        $errors = [];
        $from = self::date($values['dal']);
        $to = self::date($values['al']);

        if ($values['dal'] !== '' && $from === null) {
            $errors['dal'] = Text::get('ui.reports.errors.date');
        }

        if ($values['al'] !== '' && $to === null) {
            $errors['al'] = Text::get('ui.reports.errors.date');
        }

        if ($from !== null && $to !== null && $to->lt($from)) {
            $errors['al'] = Text::get('ui.reports.errors.period');
        }

        $basis = ReportDateBasis::tryFrom($values['data']) ?? ReportDateBasis::Created;
        $values['data'] = $basis->value;
        $status = ProposalStatus::tryFrom($values['stato']);

        $filters = new ReportFilters(
            season: $season,
            dateBasis: $basis,
            from: $from,
            to: $to,
            clubId: self::positive($values['club']),
            agentId: $onlyAgent !== null ? $onlyAgent->id : self::positive($values['agente']),
            status: $status !== ProposalStatus::NotChosen ? $status : null,
            withCancelled: $values['annullate'] === '1',
        );

        return ['filters' => $filters, 'values' => $values, 'errors' => $errors];
    }

    /**
     * Options of the filters: clubs of the proposals of the season, agents (also deactivated, whose
     * proposals stay), statuses of a group, bases of the period.
     *
     * @return array{clubs: list<array{value: string, label: string}>, agents: list<array{value: string, label: string}>, statuses: list<array{value: string, label: string}>, bases: list<array{value: string, label: string}>}
     */
    public function options(Season $season): array
    {
        $clubIds = DB::table('proposal_version_clubs')
            ->join('proposal_versions', 'proposal_versions.id', '=', 'proposal_version_clubs.proposal_version_id')
            ->join('proposals', 'proposals.id', '=', 'proposal_versions.proposal_id')
            ->where('proposals.season_id', $season->id)
            ->distinct()
            ->pluck('proposal_version_clubs.club_id');

        return [
            'clubs' => array_values(Club::query()->whereIn('id', $clubIds)->orderBy('name')->get()
                ->map(fn (Club $club): array => ['value' => (string) $club->id, 'label' => $club->name])->all()),
            'agents' => array_values(User::query()->where('role', Role::Agent->value)->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (User $agent): array => [
                    'value' => (string) $agent->id,
                    'label' => $agent->fullName().($agent->is_active ? '' : ' · '.Text::get('ui.reports.inactive_agent')),
                ])->all()),
            'statuses' => array_map(
                fn (ProposalStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
                [ProposalStatus::Draft, ProposalStatus::Submitted, ProposalStatus::Approved, ProposalStatus::Rejected, ProposalStatus::Cancelled],
            ),
            'bases' => array_map(fn (ReportDateBasis $basis): array => ['value' => $basis->value, 'label' => $basis->label()], ReportDateBasis::cases()),
        ];
    }

    private static function date(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::TIMEZONE);

        return $date !== null && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function positive(string $value): ?int
    {
        return preg_match('/^[1-9]\d{0,17}$/', $value) === 1 ? (int) $value : null;
    }
}
