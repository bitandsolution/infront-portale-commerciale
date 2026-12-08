<?php

namespace App\Domain\Users\Actions;

use App\Domain\Audit\Data\AuditSubject;
use App\Domain\Audit\Services\AuditLog;
use App\Domain\Users\Services\SendAccessLink;
use App\Enums\AccessLinkType;
use App\Enums\AuditAction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sends the activation link to the users still waiting for it, on the go-live day (D-529,
 * progettazione-tecnica §5.6.4 point 7): active users never activated and without second factor,
 * such as those created by ImportUsers. Like ResendAccessLink, a previous link stops working and
 * the password is replaced by a random one (D-280).
 *
 * Audit (D-127): user.access_link_sent for each user, author the system, in the transaction of
 * that user: a failure on one user leaves the others already sent.
 */
final class SendPendingActivations
{
    public function __construct(
        private readonly SendAccessLink $sendAccessLink,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Users waiting for the activation link, in order of surname and name; only the given
     * e-mails when $emails is not empty.
     *
     * @param  list<string>  $emails
     * @return Collection<int, User>
     */
    public function pending(array $emails = []): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereNull('activated_at')
            ->whereNull('two_factor_confirmed_at')
            ->when($emails !== [], fn ($query) => $query->whereIn('email', array_map(mb_strtolower(...), $emails)))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<string>  $emails
     * @return list<User> the users who received the link
     */
    public function handle(array $emails = []): array
    {
        $sent = [];

        foreach ($this->pending($emails) as $user) {
            $sent[] = DB::transaction(function () use ($user): User {
                /** @var User $locked */
                $locked = User::query()->lockForUpdate()->findOrFail($user->id);

                $locked->forceFill(['password' => Str::random(64)])->save();

                $this->audit->record(
                    AuditAction::UserAccessLinkSent,
                    null,
                    AuditSubject::user($locked),
                    new: ['access_link' => AccessLinkType::Activation->value],
                );

                ($this->sendAccessLink)($locked, AccessLinkType::Activation);

                return $locked;
            });
        }

        return $sent;
    }
}
