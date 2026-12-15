<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Data\DigestOutcome;
use App\Domain\Notifications\Data\DigestRow;
use App\Domain\Notifications\Data\DigestSection;
use App\Domain\Settings\Services\Settings;
use App\Enums\DocumentStatus;
use App\Enums\NotificationType;
use App\Enums\ProposalStatus;
use App\Enums\Role;
use App\Mail\DailyDigestMail;
use App\Models\Document;
use App\Models\NotificationLog;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\User;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Daily digest of the proposals to admins and managers (D-541…D-543; slice RN, RN-01), sent by the
 * command notifications:daily-digest, scheduled every 15 minutes.
 *
 * - Due when the setting is on, on Monday to Friday (also Saturday and Sunday with the setting) and
 *   from the chosen time, in Europe/Rome (D-542).
 * - Once a day per recipient: the register of the e-mails (notification_logs, type daily_digest)
 *   tells whether today's digest already left. Nothing to report = no e-mail, and the day stays free.
 * - Recipients: active and activated admins and managers, as the e-mail of the sending for approval
 *   it replaces (D-541).
 * - Sections (D-543): groups in approval with a special request, at the top (RN-02; the text stays
 *   in the detail of the group, as in the e-mail of the sending), the other groups in approval (the oldest first), drafts created or changed since the
 *   last digest of the recipient (or the last 24 hours), approved groups waiting for the choice of
 *   the client, current documents not generated. At most ROWS_PER_SECTION rows each. No amount.
 */
final class DailyDigest
{
    public const TIMEZONE = 'Europe/Rome';

    public const ROWS_PER_SECTION = 20;

    /** Drafts of the first digest of a recipient: the last 24 hours (D-543). */
    public const FIRST_DRAFTS_HOURS = 24;

    public function __construct(
        private readonly Settings $settings,
        private readonly Notifications $notifications,
    ) {}

    /**
     * Whether the digest should leave now: setting on, a sending day, the chosen time reached.
     */
    public function isDue(CarbonInterface $now): bool
    {
        if (! $this->settings->dailyDigestEnabled()) {
            return false;
        }

        $local = CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE);

        if ($local->isWeekend() && ! $this->settings->dailyDigestWeekends()) {
            return false;
        }

        return $local->format('H:i') >= $this->settings->dailyDigestTime();
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        return User::query()
            ->whereIn('role', [Role::Admin->value, Role::Manager->value])
            ->where('is_active', true)
            ->whereNotNull('activated_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Sends today's digest to every recipient who has not had it yet. $force skips the checks of
     * setting, day, time and "already sent today" (trial on the VM); $dryRun sends nothing.
     *
     * @return list<DigestOutcome>
     */
    public function run(CarbonInterface $now, bool $dryRun = false, bool $force = false): array
    {
        $now = CarbonImmutable::instance($now);
        $shared = null;
        $outcomes = [];

        foreach ($this->recipients() as $recipient) {
            if (! $force && $this->alreadySent($recipient, $now)) {
                $outcomes[] = new DigestOutcome($recipient, DigestOutcome::ALREADY_SENT, []);

                continue;
            }

            $shared ??= $this->sharedSections($now);
            $sections = $this->sections($shared, $this->drafts($this->draftsSince($recipient, $now), $now));

            if ($sections === []) {
                $outcomes[] = new DigestOutcome($recipient, DigestOutcome::EMPTY, []);

                continue;
            }

            if (! $dryRun) {
                $this->notifications->send($recipient, $this->mail($recipient, $sections, $now));
            }

            $outcomes[] = new DigestOutcome($recipient, DigestOutcome::SENT, $sections);
        }

        return $outcomes;
    }

    /**
     * Whether a digest was registered for the recipient since the start of the day in Europe/Rome.
     */
    public function alreadySent(User $recipient, CarbonInterface $now): bool
    {
        return NotificationLog::query()
            ->where('user_id', $recipient->id)
            ->where('type', NotificationType::DailyDigest->value)
            ->where('created_at', '>=', $this->startOfDay($now))
            ->exists();
    }

    /**
     * The drafts of the digest are those created or changed after the last digest of the recipient,
     * or in the last 24 hours if there is none.
     */
    public function draftsSince(User $recipient, CarbonInterface $now): CarbonImmutable
    {
        $last = NotificationLog::query()
            ->where('user_id', $recipient->id)
            ->where('type', NotificationType::DailyDigest->value)
            ->max('created_at');

        return $last !== null
            ? CarbonImmutable::parse((string) $last)
            : CarbonImmutable::instance($now)->subHours(self::FIRST_DRAFTS_HOURS);
    }

    /**
     * @param  array{special: DigestSection, pending: DigestSection, awaiting: DigestSection, failed: DigestSection}  $shared
     * @return list<DigestSection> the sections with at least one row, in the order of D-543
     */
    private function sections(array $shared, DigestSection $drafts): array
    {
        return array_values(array_filter(
            [$shared['special'], $shared['pending'], $drafts, $shared['awaiting'], $shared['failed']],
            fn (DigestSection $section): bool => $section->total() > 0,
        ));
    }

    /**
     * The sections that are the same for every recipient.
     *
     * @return array{special: DigestSection, pending: DigestSection, awaiting: DigestSection, failed: DigestSection}
     */
    private function sharedSections(CarbonImmutable $now): array
    {
        return [
            'special' => $this->pending($now, special: true),
            'pending' => $this->pending($now, special: false),
            'awaiting' => $this->awaitingChoice(),
            'failed' => $this->failedDocuments(),
        ];
    }

    /**
     * Groups whose variants are all in approval, the oldest sending first (as "Da approvare"): with
     * a special request (F10, RN-02) or without.
     */
    private function pending(CarbonImmutable $now, bool $special): DigestSection
    {
        $groups = $this->groups()
            ->where('has_special_request', $special)
            ->whereHas('proposals', fn (Builder $query) => $query->where('status', ProposalStatus::Submitted->value))
            ->whereDoesntHave('proposals', fn (Builder $query) => $query->where('status', '<>', ProposalStatus::Submitted->value))
            ->get()
            ->sortBy(fn (ProposalGroup $group): string => (string) $group->proposals->max('submitted_at'))
            ->values();

        return $this->section($special ? DigestSection::SPECIAL_REQUESTS : DigestSection::PENDING, $groups, function (ProposalGroup $group) use ($now, $special): string {
            $sent = CarbonImmutable::parse((string) $group->proposals->max('submitted_at'));

            return Text::get($special ? 'mail.digest.notes.special_request' : 'mail.digest.notes.pending', [
                'date' => $this->date($sent),
                'wait' => $this->wait($sent, $now),
            ]);
        });
    }

    /**
     * Groups whose variants are all drafts, created or changed after $since, the most recent first.
     */
    private function drafts(CarbonImmutable $since, CarbonImmutable $now): DigestSection
    {
        $groups = $this->groups()
            ->whereHas('proposals', fn (Builder $query) => $query->where('updated_at', '>=', $since))
            ->whereDoesntHave('proposals', fn (Builder $query) => $query->where('status', '<>', ProposalStatus::Draft->value))
            ->get()
            ->sortByDesc(fn (ProposalGroup $group): string => (string) $group->proposals->max('updated_at'))
            ->values();

        return $this->section(DigestSection::DRAFTS, $groups, function (ProposalGroup $group) use ($since): string {
            $created = CarbonImmutable::parse((string) $group->proposals->min('created_at'));
            $changed = CarbonImmutable::parse((string) $group->proposals->max('updated_at'));

            return $created->greaterThanOrEqualTo($since)
                ? Text::get('mail.digest.notes.draft_created', ['date' => $this->dateTime($created)])
                : Text::get('mail.digest.notes.draft_changed', ['date' => $this->dateTime($changed)]);
        });
    }

    /**
     * Approved groups with two or more variants still approved: the client has not chosen (D-410).
     */
    private function awaitingChoice(): DigestSection
    {
        $groups = $this->groups()
            ->whereHas('proposals', fn (Builder $query) => $query->where('status', ProposalStatus::Approved->value), '>=', 2)
            ->get()
            ->sortBy(fn (ProposalGroup $group): string => (string) $group->proposals->max('decided_at'))
            ->values();

        return $this->section(DigestSection::AWAITING_CHOICE, $groups, fn (ProposalGroup $group): string => Text::get(
            'mail.digest.notes.awaiting_choice',
            ['date' => $this->date(CarbonImmutable::parse((string) $group->proposals->max('decided_at')))],
        ));
    }

    /**
     * Groups whose current document could not be generated.
     */
    private function failedDocuments(): DigestSection
    {
        $failedAt = Document::query()
            ->whereNull('superseded_at')
            ->where('status', DocumentStatus::Failed->value)
            ->pluck('updated_at', 'proposal_group_id');

        $groups = $this->groups()
            ->whereIn('id', $failedAt->keys()->all())
            ->get()
            ->sortBy(fn (ProposalGroup $group): string => (string) $failedAt[$group->id])
            ->values();

        return $this->section(DigestSection::FAILED_DOCUMENTS, $groups, fn (ProposalGroup $group): string => Text::get(
            'mail.digest.notes.failed_document',
            ['date' => $this->dateTime(CarbonImmutable::parse((string) $failedAt[$group->id]))],
        ));
    }

    /**
     * @return Builder<ProposalGroup>
     */
    private function groups(): Builder
    {
        return ProposalGroup::query()->with(['client', 'agent', 'proposals']);
    }

    /**
     * @param  Collection<int, ProposalGroup>|\Illuminate\Support\Collection<int, ProposalGroup>  $groups
     * @param  callable(ProposalGroup): string  $note
     */
    private function section(string $key, iterable $groups, callable $note): DigestSection
    {
        $rows = [];
        $count = 0;

        foreach ($groups as $group) {
            $first = $group->proposals->sortBy('variant_letter')->first();

            if (! $first instanceof Proposal) {
                continue;
            }

            $count++;

            if (count($rows) >= self::ROWS_PER_SECTION) {
                continue;
            }

            $rows[] = new DigestRow(
                groupId: $group->id,
                number: $first->number,
                client: self::cell((string) $group->client?->company_name),
                agent: self::cell($group->agent->fullName()),
                note: $note($group),
                url: route('proposals.groups.show', $group),
            );
        }

        return new DigestSection($key, $rows, $count - count($rows));
    }

    /**
     * @param  list<DigestSection>  $sections
     */
    private function mail(User $recipient, array $sections, CarbonImmutable $now): DailyDigestMail
    {
        $local = $now->setTimezone(self::TIMEZONE);
        $pending = 0;

        foreach ($sections as $section) {
            if (in_array($section->key, [DigestSection::SPECIAL_REQUESTS, DigestSection::PENDING], true)) {
                $pending += $section->total();
            }
        }

        return new DailyDigestMail(
            subjectLine: Text::get($pending > 0 ? 'mail.digest.subject_pending' : 'mail.digest.subject', [
                'date' => $local->format('d/m/Y'),
                'pending' => (string) $pending,
            ]),
            greeting: Text::get('mail.greeting', ['name' => $recipient->first_name]),
            intro: Text::get('mail.digest.intro', ['date' => $local->format('d/m/Y'), 'time' => $local->format('H:i')]),
            sections: array_map(fn (DigestSection $section): array => [
                'title' => Text::get('mail.digest.sections.'.$section->key, ['count' => (string) $section->total()]),
                'rows' => array_map(fn (DigestRow $row): array => [
                    'number' => Text::get('mail.proposals.number_value', ['number' => (string) $row->number]),
                    'client' => $row->client,
                    'agent' => $row->agent,
                    'note' => $row->note,
                    'url' => $row->url,
                ], $section->rows),
                'more' => $section->more > 0 ? Text::get('mail.digest.more', ['count' => (string) $section->more]) : null,
            ], $sections),
            action: Text::get('mail.digest.action'),
            url: route('pages.proposals_pending'),
            note: Text::get('mail.digest.note'),
        );
    }

    private function startOfDay(CarbonInterface $now): CarbonImmutable
    {
        return CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE)->startOfDay()->utc();
    }

    private function date(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(self::TIMEZONE)->format('d/m/Y');
    }

    private function dateTime(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(self::TIMEZONE)->format('d/m/Y H:i');
    }

    /**
     * "oggi", "da 1 giorno", "da 3 giorni": whole days in Europe/Rome.
     */
    private function wait(CarbonImmutable $since, CarbonImmutable $now): string
    {
        $days = (int) $since->setTimezone(self::TIMEZONE)->startOfDay()
            ->diffInDays($now->setTimezone(self::TIMEZONE)->startOfDay());

        return match (true) {
            $days <= 0 => Text::get('mail.digest.wait.today'),
            $days === 1 => Text::get('mail.digest.wait.one'),
            default => Text::get('mail.digest.wait.many', ['days' => (string) $days]),
        };
    }

    /**
     * A value for a cell of a Markdown table: one line, no column separator.
     */
    private static function cell(string $value): string
    {
        $value = str_replace('|', '/', Str::squish($value));

        return $value !== '' ? $value : '—';
    }
}
