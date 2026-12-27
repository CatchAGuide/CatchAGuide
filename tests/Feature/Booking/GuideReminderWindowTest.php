<?php

namespace Tests\Feature\Booking;

use App\Models\BlockedEvent;
use App\Models\Booking;
use App\Models\CalendarSchedule;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Symfony\Component\Mime\Address;
use Tests\TestCase;

/**
 * D39: the guide's "24 h left" reminder goes out only on a 48 h response window. A request with
 * the short 24 h window (tour 3 days away or less) gets the 12 h reminder only.
 */
class GuideReminderWindowTest extends TestCase
{
    use DatabaseTransactions;

    private function pendingBooking(string $guideEmail, Carbon $createdAt, Carbon $expiresAt): Booking
    {
        $guide = User::factory()->create(['language' => 'en', 'email' => $guideEmail]);

        $guiding = new Guiding();
        $guiding->forceFill([
            'title' => 'Reminder Tour '.uniqid(),
            'slug' => 'reminder-tour-'.uniqid(),
            'location' => 'Somewhere',
            'status' => 1,
            'max_guests' => 4,
            'duration' => 4,
            'fishing_type_id' => FishingType::query()->value('id'),
            'user_id' => $guide->id,
        ])->save();

        $blockedEvent = new BlockedEvent();
        $blockedEvent->forceFill([
            'from' => now()->addDays(10),
            'due' => now()->addDays(10)->addHours(4),
            'type' => 'booking',
            'user_id' => $guide->id,
        ])->save();
        CalendarSchedule::where('id', $blockedEvent->id)->delete();

        $booking = new Booking();
        $booking->forceFill([
            'guiding_id' => $guiding->id,
            'blocked_event_id' => $blockedEvent->id,
            'status' => 'pending',
            'token' => 'reminder-token-'.uniqid(),
            'is_guest' => true,
            'email' => 'guest@example.com',
            'count_of_users' => 1,
            'price' => 100,
            'expires_at' => $expiresAt,
        ])->save();
        $booking->forceFill(['created_at' => $createdAt])->saveQuietly();

        return $booking;
    }

    public function test_only_requests_with_a_48_hour_window_get_the_24_hour_reminder(): void
    {
        $long = 'long-window-'.uniqid().'@example.com';
        $short = 'short-window-'.uniqid().'@example.com';
        $this->pendingBooking($long, now()->subHours(26), now()->addHours(22));
        $this->pendingBooking($short, now()->subHours(21), now()->addHours(3));

        $this->artisan('bookings:send-guide-reminders')->assertSuccessful();

        $recipients = collect(app('mailer')->getSymfonyTransport()->messages())
            ->flatMap(fn ($sent) => array_map(fn (Address $a) => $a->getAddress(), $sent->getOriginalMessage()->getTo()))
            ->all();

        $this->assertContains($long, $recipients);
        $this->assertNotContains($short, $recipients);
    }
}
