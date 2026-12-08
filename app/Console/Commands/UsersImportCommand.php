<?php

namespace App\Console\Commands;

use App\Domain\Users\Actions\ImportUsers;
use App\Domain\Users\Data\UserImportReport;
use App\Domain\Users\Exceptions\UserActionNotAllowed;
use App\Domain\Users\Services\UserImportFile;
use App\Support\Text;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Creates the users of the CSV prepared from the old system, without sending e-mails (D-229,
 * D-529; slice F9-01). Rules in ImportUsers; file format and steps in docs/dev/utenti-avvio.md.
 *
 *   php artisan users:import storage/app/private/utenti.csv --dry-run
 *
 * --dry-run runs everything and prints the report, then rolls back.
 */
final class UsersImportCommand extends Command
{
    protected $signature = 'users:import
        {file : CSV with the columns nome, cognome, email, ruolo (optional telefono)}
        {--dry-run : Shows the report without saving anything}';

    protected $description = 'Creates the users of a CSV without sending the activation e-mails (go-live)';

    public function handle(UserImportFile $file, ImportUsers $import): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            $rows = $file->read((string) $this->argument('file'));
        } catch (UserActionNotAllowed $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        DB::beginTransaction();

        try {
            $report = $import->handle($rows);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        if ($dryRun) {
            DB::rollBack();
        } else {
            DB::commit();
        }

        $this->print($report, $dryRun);

        return self::SUCCESS;
    }

    private function print(UserImportReport $report, bool $dryRun): void
    {
        if ($dryRun) {
            $this->warn(Text::get('users.import.dry_run'));
        }

        $this->line(Text::get('users.import.created', ['count' => (string) count($report->created)]));
        foreach ($report->created as $user) {
            $this->line('  + '.$user);
        }

        $this->line(Text::get('users.import.existing', ['count' => (string) count($report->existing)]));
        foreach ($report->existing as $email) {
            $this->line('  = '.$email);
        }

        $this->line(Text::get('users.import.anomalies', ['count' => (string) count($report->anomalies)]));
        foreach ($report->anomalies as $anomaly) {
            $this->warn('  ! '.$anomaly);
        }

        $this->line(Text::get('users.import.no_mail'));
    }
}
