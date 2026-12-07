<?php

namespace App\Support\Audit;

use App\Domain\Audit\Data\AuditFilters;
use App\Enums\AccessReason;
use App\Enums\AuditAction;
use App\Enums\AuditArea;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Document;
use App\Models\Proposal;
use App\Models\User;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Audit page (M10 RB-A3, RB-A4; D-524): reading of the filters from the address, rows of the events
 * and options of the filters. Parameters of the address: dal, al (YYYY-MM-DD, Europe/Rome), utente
 * (user id or "sistema"), area, azione, oggetto (object type), id (object id), gruppo (group of
 * variants of a proposal), pagina.
 */
final class AuditPresenter
{
    public const TIMEZONE = 'Europe/Rome';

    /** Value of the "utente" filter for the events of the system (server commands). */
    public const SYSTEM_USER = 'sistema';

    /** Object types written by AuditSubject, in the order of the filter. */
    public const OBJECT_TYPES = [
        'proposal', 'document', 'client', 'commodity_sector', 'user', 'setting',
        'season', 'competition', 'competition_season', 'club', 'stadium', 'match',
        'price_list', 'led_format', 'partnership_tier', 'hospitality_variant', 'benefit_category', 'on_top_asset',
        'capacity', 'slide', 'led_mockup', 'club_kpis', 'layout_text',
    ];

    /**
     * Filters from the address, the values to show back in the form and the errors (M10 §7: end of
     * the period not before its start). A value that is not valid is ignored.
     *
     * @return array{filters: AuditFilters, values: array<string, string>, errors: array<string, string>}
     */
    public function filters(Request $request): array
    {
        $values = [];
        $errors = [];

        foreach (['dal', 'al', 'utente', 'area', 'azione', 'oggetto', 'id', 'gruppo'] as $name) {
            $value = $request->query($name);
            $values[$name] = is_string($value) ? trim($value) : '';
        }

        $from = self::date($values['dal']);
        $to = self::date($values['al']);

        if ($values['dal'] !== '' && $from === null) {
            $errors['dal'] = Text::get('ui.audit.errors.date');
        }

        if ($values['al'] !== '' && $to === null) {
            $errors['al'] = Text::get('ui.audit.errors.date');
        }

        if ($from !== null && $to !== null && $to->lt($from)) {
            $errors['al'] = Text::get('ui.audit.errors.period');
        }

        $area = AuditArea::tryFrom($values['area']);
        $action = AuditAction::tryFrom($values['azione']);
        $objectType = in_array($values['oggetto'], self::OBJECT_TYPES, true) ? $values['oggetto'] : null;

        $filters = new AuditFilters(
            from: $from,
            to: $to,
            userId: self::positive($values['utente']),
            system: $values['utente'] === self::SYSTEM_USER,
            area: $area,
            action: $action,
            objectType: $objectType,
            objectId: $objectType !== null ? self::positive($values['id']) : null,
            groupId: self::positive($values['gruppo']),
        );

        return ['filters' => $filters, 'values' => $values, 'errors' => $errors];
    }

    /**
     * @param  LengthAwarePaginator<int, AuditEvent>  $events
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, lastPage: int, from: int|null, to: int|null}
     */
    public function page(LengthAwarePaginator $events): array
    {
        /** @var list<AuditEvent> $items */
        $items = array_values($events->items());
        $groups = $this->groupsOf($items);

        return [
            'rows' => array_map(fn (AuditEvent $event): array => $this->row($event, $groups), $items),
            'total' => $events->total(),
            'page' => $events->currentPage(),
            'lastPage' => $events->lastPage(),
            'from' => $events->firstItem(),
            'to' => $events->lastItem(),
        ];
    }

    /**
     * Options of the filters: users (also deactivated, whose events stay, M10 §8), areas, actions
     * with their area, object types.
     *
     * @return array{users: list<array{value: string, label: string}>, areas: list<array{value: string, label: string}>, actions: list<array{value: string, label: string, area: string}>, objects: list<array{value: string, label: string}>}
     */
    public function options(): array
    {
        $users = User::query()->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()
            ->map(fn (User $user): array => [
                'value' => (string) $user->id,
                'label' => $user->fullName().' · '.$user->role->label().($user->is_active ? '' : ' · '.Text::get('ui.audit.inactive_user')),
            ])->values()->all();

        $actions = array_map(fn (AuditAction $action): array => [
            'value' => $action->value,
            'label' => $action->label(),
            'area' => $action->area()->value,
        ], AuditAction::cases());
        usort($actions, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return [
            'users' => [['value' => self::SYSTEM_USER, 'label' => Text::get('audit.system')], ...$users],
            'areas' => array_map(fn (AuditArea $area): array => ['value' => $area->value, 'label' => $area->label()], AuditArea::cases()),
            'actions' => $actions,
            'objects' => array_map(fn (string $type): array => ['value' => $type, 'label' => self::objectType($type)], self::OBJECT_TYPES),
        ];
    }

    /**
     * Address of the audit page filtered on a group of variants (RB-A4, D-524).
     */
    public static function groupUrl(int $groupId): string
    {
        return route('pages.audit', ['gruppo' => $groupId]);
    }

    public static function objectType(string $type): string
    {
        $label = __('audit.objects.'.$type);

        return is_string($label) && $label !== 'audit.objects.'.$type ? $label : $type;
    }

    /**
     * @param  array<string, int>  $groups  group id by "type:id" of the proposals and documents
     * @return array<string, mixed>
     */
    private function row(AuditEvent $event, array $groups): array
    {
        $action = AuditAction::tryFrom($event->action);
        $area = AuditArea::tryFrom($event->area);
        $group = $event->object_type !== null && $event->object_id !== null ? ($groups[$event->object_type.':'.$event->object_id] ?? null) : null;

        return [
            'id' => $event->id,
            'at' => $event->occurred_at->copy()->setTimezone(self::TIMEZONE)->format('d/m/Y H:i:s'),
            'user' => self::author($event),
            'area' => $area !== null ? $area->label() : $event->area,
            'action' => $action !== null ? $action->label() : $event->action,
            'actionCode' => $event->action,
            'objectType' => $event->object_type !== null ? self::objectType($event->object_type) : null,
            'objectId' => $event->object_id,
            'object' => $event->object_label,
            'objectUrl' => $group !== null ? route('proposals.groups.show', $group) : null,
            'changes' => self::changes($event),
            'reason' => self::reason($event),
            'ip' => $event->ip_address,
            'request' => $event->request_id,
        ];
    }

    /**
     * Groups of the proposals and documents of the page, for the link to the detail (FL-01). A
     * deleted draft has no group any more: its event stays without a link (M10 §8).
     *
     * @param  list<AuditEvent>  $events
     * @return array<string, int>
     */
    private function groupsOf(array $events): array
    {
        $ids = ['proposal' => [], 'document' => []];

        foreach ($events as $event) {
            if ($event->object_id !== null && isset($ids[$event->object_type ?? ''])) {
                $ids[(string) $event->object_type][] = $event->object_id;
            }
        }

        $groups = [];

        foreach (Proposal::query()->whereIn('id', $ids['proposal'])->whereNotNull('proposal_group_id')->get(['id', 'proposal_group_id']) as $proposal) {
            $groups['proposal:'.$proposal->id] = (int) $proposal->proposal_group_id;
        }

        foreach (Document::query()->whereIn('id', $ids['document'])->get(['id', 'proposal_group_id']) as $document) {
            $groups['document:'.$document->id] = $document->proposal_group_id;
        }

        return $groups;
    }

    private static function author(AuditEvent $event): string
    {
        if ($event->user_role === AuditEvent::SYSTEM) {
            return Text::get('audit.system');
        }

        if ($event->user_name === null) {
            return '—';
        }

        $role = Role::tryFrom((string) $event->user_role);

        return $event->user_name.($role !== null ? ' · '.$role->label() : '');
    }

    /**
     * Fields of the event with the value before and after (M10 §4.2). A field with only the value
     * after is a creation, one with only the value before a deletion.
     *
     * @return list<array{field: string, before: string|null, after: string|null}>
     */
    private static function changes(AuditEvent $event): array
    {
        $old = $event->old_values ?? [];
        $new = $event->new_values ?? [];
        $changes = [];

        foreach ($new as $field => $value) {
            $changes[] = [
                'field' => (string) $field,
                'before' => array_key_exists($field, $old) ? self::scalar($old[$field]) : null,
                'after' => self::scalar($value),
            ];
        }

        foreach ($old as $field => $value) {
            if (! array_key_exists($field, $new)) {
                $changes[] = ['field' => (string) $field, 'before' => self::scalar($value), 'after' => null];
            }
        }

        return $changes;
    }

    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value === null => '∅',
            is_bool($value) => $value ? Text::get('ui.audit.yes') : Text::get('ui.audit.no'),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    private static function reason(AuditEvent $event): ?string
    {
        if ($event->reason === null) {
            return null;
        }

        return $event->area === AuditArea::Access->value
            ? (AccessReason::tryFrom($event->reason)?->label() ?? $event->reason)
            : $event->reason;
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
