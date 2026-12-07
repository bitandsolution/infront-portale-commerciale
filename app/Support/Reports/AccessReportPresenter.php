<?php

namespace App\Support\Reports;

use App\Domain\Reports\Data\FailedAccess;
use App\Domain\Reports\Data\UserLogins;
use App\Domain\Reports\Services\AccessReport;
use App\Models\User;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Data of "Report › Accessi" (R-07; D-525). Filters in the address: period "dal" / "al" (dates
 * Y-m-d of Europe/Rome; by default the last 30 days up to today) for logins and failed accesses,
 * "giorni" (1…365, by default 30) for the inactive users. Dates as d/m/Y H:i in Europe/Rome.
 */
final class AccessReportPresenter
{
    public const DEFAULT_DAYS = 30;

    public const MAX_DAYS = 365;

    public function __construct(private readonly AccessReport $report) {}

    /**
     * @return array{filters: array{dal: string, al: string, giorni: string}, errors: array<string, string>, report: array<string, mixed>|null}
     */
    public function page(Request $request): array
    {
        $today = CarbonImmutable::now(AccessReport::TIMEZONE)->startOfDay();
        $values = [
            'dal' => self::text($request, 'dal') ?? $today->subDays(self::DEFAULT_DAYS - 1)->format('Y-m-d'),
            'al' => self::text($request, 'al') ?? $today->format('Y-m-d'),
            'giorni' => self::text($request, 'giorni') ?? (string) self::DEFAULT_DAYS,
        ];
        $errors = [];
        $from = self::date($values['dal']);
        $to = self::date($values['al']);
        $days = preg_match('/^\d{1,3}$/', $values['giorni']) === 1 ? (int) $values['giorni'] : null;

        if ($from === null) {
            $errors['dal'] = Text::get('ui.access_report.errors.date');
        }

        if ($to === null) {
            $errors['al'] = Text::get('ui.access_report.errors.date');
        }

        if ($from !== null && $to !== null && $to->lt($from)) {
            $errors['al'] = Text::get('ui.access_report.errors.period');
        }

        if ($days === null || $days < 1 || $days > self::MAX_DAYS) {
            $errors['giorni'] = Text::get('ui.access_report.errors.days', ['max' => (string) self::MAX_DAYS]);
        }

        if ($errors !== [] || $to === null || $days === null) {
            return ['filters' => $values, 'errors' => $errors, 'report' => null];
        }

        $logins = $this->report->logins($from, $to);
        $failures = $this->report->failures($from, $to);
        $users = User::query()->whereIn('id', array_merge(
            array_map(fn (UserLogins $row): int => $row->userId, $logins),
            array_filter(array_map(fn (FailedAccess $row): ?int => $row->userId, $failures)),
        ))->get()->keyBy('id');
        $now = CarbonImmutable::now(AccessReport::TIMEZONE);

        return ['filters' => $values, 'errors' => [], 'report' => [
            'logins' => array_map(function (UserLogins $row) use ($users): array {
                $user = $users->get($row->userId);

                return [
                    'userId' => $row->userId,
                    'name' => $user instanceof User ? $user->fullName() : $row->userName,
                    'role' => $user instanceof User ? $user->role->label() : null,
                    'active' => ! $user instanceof User || $user->is_active,
                    'count' => $row->count,
                    'lastAt' => $row->lastAt->format('d/m/Y H:i'),
                    'lastIp' => $row->lastIp,
                ];
            }, $logins),
            'failures' => array_map(function (FailedAccess $row) use ($users): array {
                $user = $row->userId !== null ? $users->get($row->userId) : null;

                return [
                    'email' => $row->email,
                    'user' => $user instanceof User ? $user->fullName() : null,
                    'attempts' => $row->attempts,
                    'lockouts' => $row->lockouts,
                    'lastAt' => $row->lastAt->format('d/m/Y H:i'),
                    'lastIp' => $row->lastIp,
                ];
            }, $failures),
            'inactive' => array_map(fn (User $user): array => [
                'userId' => $user->id,
                'name' => $user->fullName(),
                'email' => $user->email,
                'role' => $user->role->label(),
                'pendingActivation' => $user->activated_at === null,
                'lastLogin' => $user->last_login_at === null ? null : CarbonImmutable::instance($user->last_login_at)->setTimezone(AccessReport::TIMEZONE)->format('d/m/Y H:i'),
                'daysSince' => $user->last_login_at === null ? null : (int) CarbonImmutable::instance($user->last_login_at)->diffInDays($now, true),
            ], $this->report->inactive($days, $now)),
        ]];
    }

    private static function text(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function date(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, AccessReport::TIMEZONE);

        return $date !== null && $date->format('Y-m-d') === $value ? $date : null;
    }
}
