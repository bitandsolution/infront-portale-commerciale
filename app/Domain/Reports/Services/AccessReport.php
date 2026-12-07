<?php

namespace App\Domain\Reports\Services;

use App\Domain\Reports\Data\FailedAccess;
use App\Domain\Reports\Data\UserLogins;
use App\Enums\AuditAction;
use App\Enums\AuditArea;
use App\Models\AuditEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * R-07 "Accessi" (M10 §5, FL-02; D-129, D-525): from the access events of the audit, in a period of
 * days of Europe/Rome.
 *
 * - logins(): successful logins by user, most first.
 * - failures(): failed logins and wrong second-factor codes grouped by attempted e-mail (the e-mail
 *   of the user when the event names one, the typed text otherwise), with the locks, most first.
 * - inactive(): active users without a successful login since $days days, or never (the date of
 *   the last login of the user, D-209), longest first.
 */
final class AccessReport
{
    public const TIMEZONE = 'Europe/Rome';

    /** @var list<AuditAction> */
    private const FAILURES = [AuditAction::LoginFailed, AuditAction::TwoFactorFailed];

    /**
     * @return list<UserLogins>
     */
    public function logins(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $events = $this->events([AuditAction::LoginSucceeded], $from, $to)->whereNotNull('user_id');
        $rows = [];

        foreach ($events->groupBy('user_id') as $userId => $group) {
            /** @var AuditEvent $last */
            $last = $group->first();
            $rows[] = new UserLogins((int) $userId, (string) $last->user_name, $group->count(), self::local($last), $last->ip_address);
        }

        usort($rows, fn (UserLogins $a, UserLogins $b): int => $b->count <=> $a->count ?: $b->lastAt <=> $a->lastAt);

        return $rows;
    }

    /**
     * @return list<FailedAccess>
     */
    public function failures(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $events = $this->events([...self::FAILURES, AuditAction::LockedOut], $from, $to);
        $emails = User::query()->whereIn('id', $events->pluck('user_id')->filter()->unique()->all())->pluck('email', 'id');
        $groups = [];

        foreach ($events as $event) {
            $email = $event->user_id !== null ? (string) ($emails[$event->user_id] ?? $event->object_label) : (string) $event->object_label;
            $group = $groups[$email] ?? ['user' => $event->user_id, 'attempts' => 0, 'lockouts' => 0, 'last' => null];
            $group['user'] ??= $event->user_id;

            if ($event->action === AuditAction::LockedOut->value) {
                $group['lockouts']++;
            } else {
                $group['attempts']++;
            }

            // Events come newest first: the first one is the last attempt.
            $group['last'] ??= $event;
            $groups[$email] = $group;
        }

        $rows = [];

        foreach ($groups as $email => $group) {
            $rows[] = new FailedAccess((string) $email, $group['user'], $group['attempts'], $group['lockouts'], self::local($group['last']), $group['last']->ip_address);
        }

        usort($rows, fn (FailedAccess $a, FailedAccess $b): int => $b->attempts <=> $a->attempts ?: $b->lastAt <=> $a->lastAt);

        return $rows;
    }

    /**
     * @return list<User>
     */
    public function inactive(int $days, CarbonImmutable $now): array
    {
        $limit = $now->subDays($days);

        return array_values(User::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('last_login_at')->orWhere('last_login_at', '<', $limit->utc()))
            ->orderByRaw('last_login_at IS NOT NULL')
            ->orderBy('last_login_at')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->all());
    }

    /**
     * Access events of the actions in the period, newest first.
     *
     * @param  list<AuditAction>  $actions
     * @return Collection<int, AuditEvent>
     */
    private function events(array $actions, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return AuditEvent::query()
            ->where('area', AuditArea::Access->value)
            ->whereIn('action', array_map(fn (AuditAction $action): string => $action->value, $actions))
            ->where('occurred_at', '>=', $from->setTimezone(self::TIMEZONE)->startOfDay()->utc())
            ->where('occurred_at', '<', $to->setTimezone(self::TIMEZONE)->startOfDay()->addDay()->utc())
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get()
            ->toBase();
    }

    private static function local(AuditEvent $event): CarbonImmutable
    {
        return CarbonImmutable::instance($event->occurred_at)->setTimezone(self::TIMEZONE);
    }
}
