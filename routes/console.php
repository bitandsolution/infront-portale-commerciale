<?php

use App\Domain\Operations\Services\SchedulerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Scheduled jobs (progettazione-tecnica §5.5.5). In production cron runs "php artisan schedule:run"
| every minute (R2); on the development VM nothing runs by itself: the commands are run by hand.
*/

// Audit retention (RB-A2, D-210, D-211): events older than 5 years, expired IP addresses.
Schedule::command('audit:prune')
    ->dailyAt('03:15')
    ->timezone('Europe/Rome')
    ->withoutOverlapping()
    ->onOneServer();

// Calendar imports left in preview for more than 7 days (FL-02, F1-04): discarded, preview cleared.
Schedule::command('calendar-imports:prune')
    ->dailyAt('03:30')
    ->timezone('Europe/Rome')
    ->withoutOverlapping()
    ->onOneServer();

// Files of the private disk without a stored_files row, older than 24 hours (C10, PR-06), e.g. left
// by a process killed between the write and the commit.
Schedule::command('files:prune-orphans')
    ->dailyAt('03:45')
    ->timezone('Europe/Rome')
    ->withoutOverlapping()
    ->onOneServer();

// Register of the e-mails (D-209): rows older than 12 months, every Sunday.
Schedule::command('notifications:prune')
    ->weeklyOn(0, '04:00')
    ->timezone('Europe/Rome')
    ->withoutOverlapping()
    ->onOneServer();

// Daily digest of the proposals to admins and managers (D-541, D-542; RN-01): every 15 minutes, it
// sends only from the time chosen in the Settings page, once a day per recipient.
Schedule::command('notifications:daily-digest')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Charts of the Horizon panel (PR-08): a snapshot of the queue metrics every 5 minutes.
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Heartbeat of the scheduler for /health (PR-09): older than 10 minutes means that cron is not running.
Schedule::call(function (): void {
    app(SchedulerHeartbeat::class)->beat();
})
    ->name('operations:scheduler-heartbeat')
    ->everyMinute();
