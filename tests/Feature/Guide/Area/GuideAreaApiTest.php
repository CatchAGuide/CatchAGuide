<?php

namespace Tests\Feature\Guide\Area;

use App\Enums\GuideStatus;
use App\Events\BookingStatusChanged;
use App\Http\Livewire\Guide\Bookings;
use App\Http\Livewire\Guide\Overview;
use App\Models\Booking;
use App\Models\CalendarSchedule;
use App\Models\FinanceItem;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;
use App\Models\BookingStatusChange;

/**
 * /api/guide/* for the six newer pages (Overview, Bookings, To-dos, Calendar, Reviews,
 * Invoices; plan D-3) and the "Day no longer available" state on a booking card.
 */
class GuideAreaApiTest extends TestCase
{
    use DatabaseTransactions;

    private const MESSAGE = 'Sorry, I am fully booked that day — but the other dates would work really well for me.';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost', 'guide_area.enabled' => true]);
        URL::forceRootUrl('http://localhost');
        Event::fake([BookingStatusChanged::class]);
    }

    private function guide(): User
    {
        $guide = User::factory()->create(['firstname' => 'Lars', 'is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED, 'language' => 'en']);
        $guide->forceFill(['guide_area_beta' => true])->save();

        return $guide->fresh(['information']);
    }

    private function tour(User $guide, array $extra = []): Guiding
    {
        $guiding = new Guiding;
        $guiding->forceFill(array_merge([
            'title' => 'Pike by boat '.uniqid(), 'slug' => 'pike-'.uniqid(), 'location' => 'Wedel', 'status' => 1,
            'max_guests' => 4, 'duration' => 6, 'duration_type' => 'hours', 'price' => 520, 'price_type' => 'per_tour',
            'fishing_type_id' => FishingType::query()->value('id'), 'user_id' => $guide->id,
        ], $extra))->save();

        return $guiding;
    }

    private function booking(Guiding $tour, string $status, string $date, array $extra = []): Booking
    {
        $schedule = CalendarSchedule::create(['type' => 'tour_request', 'date' => $date, 'guiding_id' => $tour->id, 'user_id' => $tour->user_id]);
        $booking = new Booking;
        $booking->forceFill(array_merge([
            'guiding_id' => $tour->id, 'blocked_event_id' => $schedule->id, 'status' => $status, 'token' => 'api-'.uniqid(),
            'is_guest' => true, 'user_id' => 999999, 'email' => 'guest-'.uniqid().'@example.com', 'phone' => '151 2345 6789',
            'phone_country_code' => '+49', 'count_of_users' => 2, 'price' => 520, 'cag_percent' => 52,
            'book_date' => $date, 'expires_at' => now()->addDays(2),
        ], $extra))->save();
        $schedule->update(['booking_id' => $booking->id]);

        return $booking->fresh();
    }

    private function day(int $daysAhead): string
    {
        return now()->addDays($daysAhead)->toDateString();
    }

    public function test_the_api_needs_a_signed_in_guide_area_guide(): void
    {
        $this->getJson(route('api.guide.bookings.index'))->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['is_guide' => 0]));
        $this->getJson(route('api.guide.overview'))->assertForbidden();
    }

    public function test_bookings_list_is_scoped_filtered_and_counted(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $open = $this->booking($tour, 'pending', $this->day(10));
        $confirmed = $this->booking($tour, 'accepted', $this->day(12));
        $theirs = $this->booking($this->tour($this->guide()), 'pending', $this->day(10));

        Sanctum::actingAs($guide);
        $response = $this->getJson(route('api.guide.bookings.index'))->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$open->id, $confirmed->id], $ids);
        $response->assertJsonPath('meta.counts.open', 1)->assertJsonPath('meta.counts.confirmed', 1)->assertJsonPath('meta.total', 2);

        $this->getJson(route('api.guide.bookings.index', ['status' => 'open']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $open->id)
            // The guest's contact stays hidden until the guide accepts (spec BK-08).
            ->assertJsonPath('data.0.guest.email', null);
        $this->getJson(route('api.guide.bookings.index', ['status' => 'nope']))->assertUnprocessable();

        $this->getJson(route('api.guide.bookings.show', $confirmed->id))->assertOk()->assertJsonPath('data.guest.email', $confirmed->email);
        $this->getJson(route('api.guide.bookings.show', $theirs->id))->assertNotFound();
        $this->postJson(route('api.guide.bookings.accept', $theirs->id))->assertNotFound();
        $this->assertSame('pending', $theirs->fresh()->status);
    }

    public function test_accept_confirms_and_a_taken_day_answers_409_with_the_day_unavailable_card(): void
    {
        $guide = $this->guide();
        $date = $this->day(14);
        $first = $this->booking($this->tour($guide), 'pending', $date);
        $second = $this->booking($this->tour($guide), 'pending', $date);

        Sanctum::actingAs($guide);
        $this->postJson(route('api.guide.bookings.accept', $first->id))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.guest.email', $first->email);

        // The other open request on that day can now only be declined (spec 4.5 / 5.6).
        $this->getJson(route('api.guide.bookings.show', $second->id))
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.day_unavailable', true)
            ->assertJsonPath('data.can_accept', false)
            ->assertJsonPath('data.can_decline', true)
            ->assertJsonPath('data.status_label', __('guide_area.bookings.status.day_unavailable'));

        $this->postJson(route('api.guide.bookings.accept', $second->id))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'day_taken')
            ->assertJsonPath('data.day_unavailable', true);
        $this->assertSame('pending', $second->fresh()->status);
    }

    public function test_the_page_shows_day_no_longer_available_with_decline_only(): void
    {
        $guide = $this->guide();
        $date = $this->day(14);
        $this->booking($this->tour($guide), 'accepted', $date);
        $open = $this->booking($this->tour($guide), 'pending', $date);
        $free = $this->booking($this->tour($guide), 'pending', $this->day(20));

        Livewire::actingAs($guide)->test(Bookings::class, ['status' => 'open'])
            ->assertSee(__('guide_area.bookings.status.day_unavailable'))
            ->assertSee(__('guide_area.bookings.day_unavailable_hint'))
            ->assertDontSeeHtml('wire:click="accept('.$open->id.')"')
            ->assertSeeHtml(e(route('profile.guidebookings.reject', $open->id)))
            ->assertSeeHtml('wire:click="accept('.$free->id.')"');

        Livewire::actingAs($guide)->test(Overview::class)
            ->assertSee(__('guide_area.bookings.day_unavailable_short'))
            ->assertDontSeeHtml('wire:click="accept('.$open->id.')"')
            ->assertSeeHtml('wire:click="accept('.$free->id.')"');
    }

    public function test_an_expired_request_answers_410(): void
    {
        $guide = $this->guide();
        $booking = $this->booking($this->tour($guide), 'cancelled', $this->day(10), ['expires_at' => now()->subHour()]);
        $booking->statusChanges()->create(['from_status' => 'pending', 'to_status' => 'cancelled', 'reason' => BookingStatusChange::REASON_EXPIRED]);

        Sanctum::actingAs($guide);
        $this->postJson(route('api.guide.bookings.accept', $booking->id))
            ->assertStatus(410)
            ->assertJsonPath('reason', 'expired')
            ->assertJsonPath('data.status', 'expired');
    }

    public function test_decline_and_cancel_follow_the_page_rules(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $open = $this->booking($tour, 'pending', $this->day(10));
        $confirmed = $this->booking($tour, 'accepted', $this->day(12));

        Sanctum::actingAs($guide);
        $this->postJson(route('api.guide.bookings.decline', $open->id), ['message' => 'Too short', 'alternative_dates' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message', 'alternative_dates']);
        $this->postJson(route('api.guide.bookings.decline', $open->id), ['message' => self::MESSAGE, 'alternative_dates' => [$this->day(20), $this->day(21), $this->day(22), $this->day(23)]])
            ->assertJsonValidationErrors(['alternative_dates']);

        $this->postJson(route('api.guide.bookings.decline', $open->id), ['message' => self::MESSAGE, 'alternative_dates' => [$this->day(21), $this->day(20)]])
            ->assertOk()
            ->assertJsonPath('data.status', 'declined')
            ->assertJsonPath('data.alternative_dates', [$this->day(20), $this->day(21)]);
        $this->postJson(route('api.guide.bookings.decline', $open->id), ['message' => self::MESSAGE, 'alternative_dates' => [$this->day(20)]])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'not_open');

        $this->postJson(route('api.guide.bookings.cancel', $confirmed->id), [])->assertJsonValidationErrors(['reason']);
        $this->postJson(route('api.guide.bookings.cancel', $confirmed->id), ['reason' => 'weather'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'weather');
    }

    public function test_overview_and_optimization(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $open = $this->booking($tour, 'pending', $this->day(5));
        $this->booking($tour, 'accepted', $this->day(8));
        $reviewed = $this->booking($tour, 'accepted', $this->day(-20));
        Review::query()->create(['guide_id' => $guide->id, 'guiding_id' => $tour->id, 'booking_id' => $reviewed->id, 'user_id' => 999999, 'overall_score' => 9, 'guide_score' => 9, 'region_water_score' => 9, 'comment' => 'Great day', 'is_automatic' => false]);

        Sanctum::actingAs($guide);
        $this->getJson(route('api.guide.overview'))
            ->assertOk()
            ->assertJsonPath('data.open_count', 1)
            ->assertJsonPath('data.requests.0.id', $open->id)
            ->assertJsonCount(1, 'data.upcoming')
            ->assertJsonPath('data.tours', ['live' => 1, 'total' => 1])
            ->assertJsonPath('data.latest_review.comment', 'Great day')
            ->assertJsonStructure(['data' => ['optimization' => ['score', 'open', 'top_todos'], 'vouchers']]);

        $this->getJson(route('api.guide.optimization'))
            ->assertOk()
            ->assertJsonStructure(['data' => ['score', 'open', 'sections', 'open_checks']]);
    }

    public function test_calendar_days_blocking_and_tour_switches(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $other = $this->tour($guide);
        $foreign = $this->tour($this->guide());
        $booked = $this->day(3);
        $this->booking($tour, 'accepted', $booked);

        Sanctum::actingAs($guide);
        $days = $this->getJson(route('api.guide.calendar.index', ['from' => $this->day(1), 'to' => $this->day(5)]))
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonCount(2, 'meta.tours')
            ->json('data');
        $this->assertSame('booked', collect($days)->firstWhere('date', $booked)['state']);
        $this->getJson(route('api.guide.calendar.index', ['from' => $this->day(1), 'to' => $this->day(120)]))->assertUnprocessable();
        $this->getJson(route('api.guide.calendar.index'))->assertOk()->assertJsonPath('meta.from', now()->startOfMonth()->toDateString());

        // The booked day is skipped, the others are blocked for all tours.
        $this->postJson(route('api.guide.calendar.block'), ['from' => $this->day(2), 'to' => $this->day(4), 'note' => 'Holiday'])
            ->assertCreated()
            ->assertJsonPath('data', ['blocked' => 2, 'skipped' => 1]);
        $this->postJson(route('api.guide.calendar.block'), ['from' => $this->day(-1)])->assertJsonValidationErrors(['from']);

        $this->postJson(route('api.guide.calendar.unblock'), ['date' => $this->day(2)])
            ->assertOk()
            ->assertJsonPath('data.removed', 1)
            ->assertJsonPath('data.day.state', 'available');

        $this->putJson(route('api.guide.calendar.date-override', ['guiding' => $other->id, 'date' => $this->day(6)]), ['state' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.state', 'partial');
        $this->putJson(route('api.guide.calendar.date-override', ['guiding' => $other->id, 'date' => $this->day(6)]), ['state' => 'open'])
            ->assertOk()
            ->assertJsonPath('data.state', 'available');
        $this->putJson(route('api.guide.calendar.date-override', ['guiding' => $foreign->id, 'date' => $this->day(6)]), ['state' => 'closed'])
            ->assertNotFound();

        // On a whole-day block, "open" opens the tour for that date only.
        $this->postJson(route('api.guide.calendar.block'), ['from' => $this->day(7)])->assertCreated();
        $this->putJson(route('api.guide.calendar.date-override', ['guiding' => $other->id, 'date' => $this->day(7)]), ['state' => 'open'])
            ->assertOk()
            ->assertJsonPath('data.state', 'partial');
        // The booked day stays closed for every tour: 409.
        $this->putJson(route('api.guide.calendar.date-override', ['guiding' => $other->id, 'date' => $booked]), ['state' => 'open'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'not_openable');
    }

    public function test_calendar_export_options_and_foreign_connections(): void
    {
        $guide = $this->guide();

        Sanctum::actingAs($guide);
        $url = $this->getJson(route('api.guide.calendar.connections'))
            ->assertOk()
            ->assertJsonPath('data.connections', [])
            ->assertJsonPath('data.export.include_pending', true)
            ->json('data.export.url');

        $this->putJson(route('api.guide.calendar.export'), ['include_blocks' => true])
            ->assertOk()
            ->assertJsonPath('data.export.include_blocks', true)
            ->assertJsonPath('data.export.include_pending', true);

        $this->assertNotSame($url, $this->postJson(route('api.guide.calendar.export-token'))->assertOk()->json('data.export.url'));

        $this->postJson(route('api.guide.calendar.connections.store'), ['url' => 'not a url'])->assertJsonValidationErrors(['url']);
        $this->postJson(route('api.guide.calendar.connections.sync', 99999999))->assertNotFound();
        $this->deleteJson(route('api.guide.calendar.connections.destroy', 99999999))->assertNotFound();
    }

    public function test_reviews_reading_does_not_mark_seen_until_the_client_says_so(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $mine = Review::query()->create(['guide_id' => $guide->id, 'guiding_id' => $tour->id, 'booking_id' => $this->booking($tour, 'accepted', $this->day(-20))->id, 'user_id' => 999999, 'overall_score' => 10, 'guide_score' => 10, 'region_water_score' => 9, 'comment' => 'So patient', 'is_automatic' => false]);
        $otherGuide = $this->guide();
        $theirTour = $this->tour($otherGuide);
        $theirs = Review::query()->create(['guide_id' => $otherGuide->id, 'guiding_id' => $theirTour->id, 'booking_id' => $this->booking($theirTour, 'accepted', $this->day(-20))->id, 'user_id' => 999999, 'overall_score' => 7, 'guide_score' => 7, 'region_water_score' => 7, 'comment' => 'Fine', 'is_automatic' => false]);

        Sanctum::actingAs($guide);
        $this->getJson(route('api.guide.reviews.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_new', true)
            ->assertJsonPath('meta.summary.count', 1)
            ->assertJsonPath('meta.unseen', 1);
        $this->assertNull($mine->fresh()->seen_by_guide_at);

        $this->postJson(route('api.guide.reviews.seen'), ['ids' => [$mine->id, $theirs->id]])
            ->assertOk()
            ->assertJson(['marked' => 1, 'unseen' => 0]);
        $this->assertNotNull($mine->fresh()->seen_by_guide_at);
        $this->assertNull($theirs->fresh()->seen_by_guide_at);
    }

    public function test_invoices_for_a_year(): void
    {
        // Mid-year, so "a past day this year" exists (on 1 January it fell into last year).
        $this->travelTo(now()->setDate((int) now()->year, 6, 15)->setTime(12, 0));
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $past = now()->startOfYear()->addDays(10);
        if ($past->isFuture()) {
            $past = now()->subDay();
        }
        $done = $this->booking($tour, 'accepted', $past->toDateString(), ['created_at' => $past->copy()->subDays(5)]);
        $item = new FinanceItem;
        $item->forceFill(['billable_type' => $done->getMorphClass(), 'billable_id' => $done->id, 'invoice_status' => 'sent', 'invoice_sent_at' => $past->copy()->addDay(), 'gross_amount' => 520, 'commission_amount' => 52, 'currency' => 'EUR', 'paid_status' => 'unpaid', 'invoice_due_at' => now()->subDay()])->save();

        Sanctum::actingAs($guide);
        $this->getJson(route('api.guide.invoices.index'))
            ->assertOk()
            ->assertJsonPath('meta.year', (int) now()->year)
            ->assertJsonPath('meta.summary.value', 520)
            ->assertJsonPath('meta.summary.commission', 52)
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonPath('data.0.status', 'overdue')
            ->assertJsonPath('data.0.commission', 52)
            ->assertJsonPath('data.0.booking_id', $done->id);

        // An unknown year falls back to the newest one.
        $this->getJson(route('api.guide.invoices.index', ['year' => 2001]))->assertOk()->assertJsonPath('meta.year', (int) now()->year);
    }
}
