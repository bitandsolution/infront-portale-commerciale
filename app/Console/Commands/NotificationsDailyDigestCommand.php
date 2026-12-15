<?php

namespace App\Console\Commands;

use App\Domain\Notifications\Data\DigestOutcome;
use App\Domain\Notifications\Data\DigestSection;
use App\Domain\Notifications\Services\DailyDigest;
use App\Support\Text;
use Illuminate\Console\Command;

/**
 * Daily digest of the proposals to admins and managers (D-541…D-543; RN-01). Scheduled every 15
 * minutes in routes/console.php: it sends only when the digest is due (setting on, sending day,
 * chosen time reached) and once a day per recipient. On the development VM the scheduler does not
 * run by itself: run the command by hand, with --force to skip the checks and --dry-run to see what
 * would be sent.
 */
class NotificationsDailyDigestCommand extends Command
{
    /** @var string */
    protected $signature = 'notifications:daily-digest
        {--force : Send now, whatever the setting, the day, the time and the digests already sent today}
        {--dry-run : Show what would be sent, without sending}';

    /** @var string */
    protected $description = 'Send the daily digest of the proposals to admins and managers';

    public function handle(DailyDigest $digest): int
    {
        $force = (bool) $this->option('force');
        $now = now();

        if (! $force && ! $digest->isDue($now)) {
            $this->line(Text::get('mail.digest.command.not_due'));

            return self::SUCCESS;
        }

        $outcomes = $digest->run($now, (bool) $this->option('dry-run'), $force);

        if ($outcomes === []) {
            $this->line(Text::get('mail.digest.command.no_recipients'));
        }

        foreach ($outcomes as $outcome) {
            $key = $outcome->result === DigestOutcome::SENT && $this->option('dry-run') ? 'dry_run' : $outcome->result;

            $this->line(Text::get('mail.digest.command.'.$key, [
                'name' => $outcome->recipient->fullName(),
                'sections' => implode(', ', array_map(
                    fn (DigestSection $section): string => Text::get('mail.digest.sections.'.$section->key, ['count' => (string) $section->total()]),
                    $outcome->sections,
                )),
            ]));
        }

        return self::SUCCESS;
    }
}
