<?php

namespace App\Console\Commands;

use App\Domain\Users\Actions\SendPendingActivations;
use App\Models\User;
use App\Support\Text;
use Illuminate\Console\Command;

/**
 * Sends the activation link to every user still waiting for it, on the go-live day (D-529,
 * progettazione-tecnica §5.6.4 point 7; slice F9-01). Asks for confirmation; --dry-run only lists
 * the users, --email limits the sending to the given users.
 *
 *   php artisan users:send-activations --dry-run
 *   php artisan users:send-activations --email=mario.rossi@example.test
 */
final class UsersSendActivationsCommand extends Command
{
    protected $signature = 'users:send-activations
        {--email=* : Only these users (repeatable)}
        {--dry-run : Lists the users without sending anything}';

    protected $description = 'Sends the activation link to the users still waiting for it (go-live)';

    public function handle(SendPendingActivations $activations): int
    {
        /** @var list<string> $emails */
        $emails = array_values(array_filter((array) $this->option('email'), is_string(...)));
        $pending = $activations->pending($emails);

        $this->line(Text::get('users.activations.pending', ['count' => (string) $pending->count()]));
        foreach ($pending as $user) {
            $this->line('  · '.self::describe($user));
        }

        if ($pending->isEmpty() || $this->option('dry-run')) {
            if ($this->option('dry-run')) {
                $this->warn(Text::get('users.activations.dry_run'));
            }

            return self::SUCCESS;
        }

        if (! $this->confirm(Text::get('users.activations.confirm', ['count' => (string) $pending->count()]))) {
            $this->line(Text::get('users.activations.cancelled'));

            return self::SUCCESS;
        }

        $sent = $activations->handle($emails);

        $this->info(Text::get('users.activations.sent', ['count' => (string) count($sent)]));

        return self::SUCCESS;
    }

    private static function describe(User $user): string
    {
        return $user->first_name.' '.$user->last_name.' <'.$user->email.'>, '.$user->role->label();
    }
}
