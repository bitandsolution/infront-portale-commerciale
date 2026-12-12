<?php

namespace App\Console\Development;

use App\Support\Text;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demo of 14/12/2026: wipes every datum of the portal on the VM (proposals, clients, sports data,
 * library, documents, audit) and keeps only the users, with their passwords and two-factor
 * secrets; then prepares the extended data of the demo (`demo:prepare --estesa`).
 * Registered only in local and testing (AppServiceProvider), never in production.
 */
class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset {--force : Senza conferma}';

    protected $description = 'Ripulisce il database tenendo gli utenti e carica i dati estesi della demo (solo sviluppo)';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error(Text::get('demo.console.reset.only_local'));

            return self::FAILURE;
        }

        /** @var list<array<string, mixed>> $users */
        $users = DB::table('users')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->values()->all();

        if ($users === []) {
            $this->error(Text::get('demo.console.reset.no_users'));

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm(Text::get('demo.console.reset.confirm'))) {
            $this->line(Text::get('demo.console.reset.cancelled'));

            return self::SUCCESS;
        }

        $emails = implode(', ', array_map(fn (array $user): string => (string) $user['email'], $users));
        $this->line(Text::get('demo.console.reset.saved', ['users' => $emails]));
        $this->line(Text::get('demo.console.reset.fresh'));

        if ($this->call('migrate:fresh', ['--seed' => true, '--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        // The seeder creates the development users again: they are replaced by the saved ones, with
        // the same ids, passwords, two-factor secrets and activation (the self reference of
        // deactivated_by needs the constraints off while the rows go in).
        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction(function () use ($users): void {
                DB::table('users')->delete();

                foreach (array_chunk($users, 50) as $chunk) {
                    DB::table('users')->insert($chunk);
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->line(Text::get('demo.console.reset.restored', ['users' => (string) count($users)]));
        $this->call('cache:clear');

        return $this->call('demo:prepare', ['--estesa' => true]);
    }
}
