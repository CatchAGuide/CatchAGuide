<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/** D40: the guide's reminder 2 days before the tour runs only with the CRM (go-live, D43). */
class GuideUpcomingTourReminderScheduleTest extends TestCase
{
    private function dueEvent(): ?object
    {
        foreach (app(Schedule::class)->events() as $event) {
            if (str_contains((string) $event->command, 'bookings:send-guide-upcoming-tour-reminders')) {
                return $event;
            }
        }

        return null;
    }

    public function test_reminder_is_scheduled_hourly_and_only_runs_with_the_crm_on(): void
    {
        $event = $this->dueEvent();
        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);

        config(['crm.enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));

        config(['crm.enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }
}
