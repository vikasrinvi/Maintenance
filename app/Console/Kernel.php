<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // PM due check, overdue alerts, low stock, AMC expiry, compliance reminders. Safe to run repeatedly.
        $schedule->command('pm:run-schedulers')->dailyAt('06:00')->withoutOverlapping();

        // Running-hour based PM can become due at any time of day, so check more often
        $schedule->command('pm:run-schedulers --only=pm')->everyFourHours()->withoutOverlapping();

        // Requests waiting too long (critical ones after 30 minutes by default)
        $schedule->command('pm:run-schedulers --only=escalation')->everyFiveMinutes()->withoutOverlapping();

        // Sends the queued alert emails, so no separate queue worker is needed on the server
        $schedule->command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5);

        // New machines and departments from the ERP every night, when switched on in .env
        if (config('app.erp_sync')) {
            $schedule->command('erp:sync')->dailyAt('02:15')->withoutOverlapping();
        }
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
