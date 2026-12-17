<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Driven on the VPS by /etc/cron.d/library-fokara (schedule:run every
        // minute, as www-data). Until 2026-12-17 that cron did not exist and
        // nothing here ever ran, silently: each task now appends its output
        // to storage/logs/scheduler.log, so a run (or its absence) shows.
        $log = storage_path('logs/scheduler.log');

        $schedule->command('interests:decay')->dailyAt('03:30')->appendOutputTo($log);
        // Replaces staging:prune-images, which served the retired pending_books
        // ingest queue. Clears api: catalogue rows adopted but never reviewed.
        $schedule->command('catalogue:prune-api-drafts')->dailyAt('04:00')->appendOutputTo($log);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
