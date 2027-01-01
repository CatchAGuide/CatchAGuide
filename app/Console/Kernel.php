<?php

namespace App\Console;

use App\Services\Queue\QueueRecoveryService;
use App\Services\ScheduledTaskService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * All tasks are configured in config/scheduled_tasks.php and managed from
     * Admin → Guiding attributes → Scheduled tasks.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Shared hosting has no persistent queue worker process — the cron job that used to
        // hit the now-removed /api/queue/run-worker route was the only thing draining the
        // "database" queue. Drain it here instead, riding the existing per-minute schedule:run cron.
        // The overlap lock expires after 5 minutes (default is 24h) so a killed run can't block
        // the queue for a day — a healthy run finishes within --max-time=50 seconds.
        $schedule->command(QueueRecoveryService::WORKER_COMMAND)
                ->everyMinute()
                ->withoutOverlapping(5);

        // Self-heals a stalled queue (clears the stale queue:work lock and drains the queue),
        // and only emails admins if jobs (booking confirmation emails, etc.) are still stuck
        // afterwards. See app/Console/Commands/MonitorQueueHealth.php.
        $schedule->command('queue:monitor-health')
                ->everyFifteenMinutes()
                ->withoutOverlapping(30);

        $schedule->command('update:booking-status')->hourly();
        $schedule->command('bookings:send-guest-reviews')->hourly();
        // Automatic "successfully completed fishing tour" reviews are disabled (Dec 2026): they are
        // hidden from the site and ratings (Review global scope), so don't schedule new ones.
        // Account & security: clear the old account type's data 30 days after a switch.
        $schedule->command('guide-area:purge-account-type-data')->dailyAt('03:20')->withoutOverlapping();
        $schedule->command('bookings:send-guest-tour-reminders')->hourly();
        $schedule->command('bookings:send-guide-reminders')->hourly();
        $schedule->command('bookings:send-guide-reminders-12hrs')->hourly();
        // D40: the guide gets a reminder 2 days before the tour, like the guest. The command and
        // mail existed but were never scheduled; it starts with the CRM go-live (D43).
        $schedule->command('bookings:send-guide-upcoming-tour-reminders')->hourly()
            ->when(fn () => (bool) config('crm.enabled'));
      
        // Precompute catalog filter maps (guidings listing + offers tours/trips/camps)
        $schedule->command('catalog:generate-filters --dump')
                ->hourly()
                ->withoutOverlapping()
                ->runInBackground();

        // Pre-translate listing titles/locations so live page renders never wait on a
        // cache-miss Google Translate call. No-ops (zero API calls) once everything is warm.
        $schedule->command('translations:warm')
                ->everyFifteenMinutes()
                ->withoutOverlapping()
                ->runInBackground()
                ->appendOutputTo(storage_path('logs/translations-warm.log'));
                
        // Warm file existence cache every 2 hours
        // $schedule->command('cache:warm-files')
        //         ->everyTwoHours()
        //         ->withoutOverlapping()
        //         ->runInBackground();
                
        // Image cleanup: report + fix DB refs to missing files (no orphan deletion by default)
        // $schedule->command('images:cleanup --report-only')
        //         ->weeklyOn(0, '03:00')
        //         ->appendOutputTo(storage_path('logs/image-cleanup.log'));
        // To also fix DB: add --fix-db --no-dry-run. To delete orphans: --delete-orphans --backup --no-dry-run
                
        $schedule->command('generate:sitemap')->daily()->runInBackground();

        // IndexNow (Bing): product and article URLs changed in the last hour. The daily sitemap
        // run above pings every other section. No-op unless INDEXNOW_ENABLED and INDEXNOW_KEY are set.
        $schedule->command('indexnow:submit')
                ->hourlyAt(25)
                ->withoutOverlapping(30)
                ->runInBackground();

        // Offers past their "valid until" date become expired (Admin › Sales › Offers).
        $schedule->command('sales:expire-offers')->dailyAt('01:10')->withoutOverlapping();

        // CRM: travelled Booked cases become Completed (no-op while CRM_ENABLED is off).
        $schedule->command('crm:daily')->dailyAt('01:40')->withoutOverlapping();

        // Purge threat_intelligence rows older than retention window (default 7 days)
        $schedule->command('threat-intelligence:cleanup')
                ->dailyAt('03:30')
                ->withoutOverlapping()
                ->runInBackground()
                ->appendOutputTo(storage_path('logs/threat-intelligence-cleanup.log'));
        
        $schedule->command('media:purge-trash')
                ->dailyAt('04:15')
                ->withoutOverlapping()
                ->runInBackground()
                ->appendOutputTo(storage_path('logs/media-trash-purge.log'));

        // Process vacation translations for admin changes daily (defaults to EN and DE languages)
        // $schedule->command('vacation:translate --admin-changes --relations')
        //         ->daily()
        //         ->withoutOverlapping()
        //         ->runInBackground();

        // $schedule->command('guiding:translate --detect-language')
        //                 ->daily()
        //                 ->withoutOverlapping()
        //                 ->runInBackground();

        // iCal Feed Sync Scheduling
        // Sync all iCal feeds every 2 hours (adjust frequency as needed)
        $schedule->command('ical:sync-feeds')
                ->everyTwoHours()
                ->withoutOverlapping()
                ->runInBackground()
                ->appendOutputTo(storage_path('logs/ical-sync.log'));

        // Finance: auto-send guide invoices after tour date (3/7/10-day retries)
        // $schedule->command('finance:auto-send-guide-invoices')
        //         ->dailyAt('03:10')
        //         ->withoutOverlapping()
        //         ->runInBackground()
        //         ->appendOutputTo(storage_path('logs/finance-invoices.log'));



        /// FOR ADMIN SIDE SCHEDULER CONFIGURATION
        // app(ScheduledTaskService::class)->register($schedule);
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
