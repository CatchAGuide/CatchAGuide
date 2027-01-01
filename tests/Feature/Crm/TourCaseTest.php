<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Enums\GuideStatus;
use App\Events\BookingStatusChanged;
use App\Models\Booking;
use App\Models\CalendarSchedule;
use App\Models\Crm\CrmCase;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\User;
use App\Services\Crm\CaseWorkflow;
use App\Services\Crm\Rules\TourCaseRules;
use App\Services\Crm\Sources\BookingCaseSource;
use App\Services\HelperService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

/**
 * Phase 3: tour bookings as cases. Requested → Booked (accept for the guide) → Completed (daily
 * check) → Closed (paid), Lost from declined/expired/cancelled, and editing inside the case.
 */
class TourCaseTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([BookingStatusChanged::class]);
    }

    public function test_a_booking_request_becomes_a_requested_case_sharing_its_number(): void
    {
        $booking = $this->booking('pending', 10);
        $case = $this->caseOf($booking);

        $this->assertSame(ProductType::Tour, $case->product_type);
        $this->assertSame(ProcessType::System, $case->process_type);
        $this->assertSame(CaseStatus::OfferSent, $case->status);
        $this->assertNull($case->follow_up_date, 'the guide is reminded automatically');
        $this->assertSame($case->case_number, $booking->refresh()->booking_number);
        $this->assertSame(2, $case->guests);
        $this->assertSame($booking->guiding_id, $case->listing_id);
        $this->assertSame(__('crm.status.offer_sent_tour'), $case->status->label(ProductType::Tour));
    }

    public function test_guide_running_out_of_time_is_an_immediate_call(): void
    {
        $booking = $this->booking('pending', 10, ['expires_at' => now()->addHours(3)]);
        $case = $this->caseOf($booking);

        $task = app(CaseWorkflow::class)->nextTask($case);
        $this->assertSame(TourCaseRules::TASK_CALL_GUIDE, $task->key);
        $this->assertTrue($task->immediate);
        $this->assertTrue(app(TourCaseRules::class)->immediateCandidates()->whereKey($case->id)->exists());

        $relaxed = $this->caseOf($this->booking('pending', 11, ['expires_at' => now()->addHours(20)]));
        $this->assertNull(app(CaseWorkflow::class)->nextTask($relaxed));
    }

    public function test_accept_for_the_guide_books_the_tour_and_names_the_guide(): void
    {
        $employee = $this->employee();
        $booking = $this->booking('pending', 10);
        $case = $this->caseOf($booking);

        $this->actingAs($employee, 'employees')
            ->post(route('backoffice.sales.cases.tour.accept', $case))
            ->assertRedirect(route('backoffice.sales.cases.show', $case))
            ->assertSessionHas('crm_notice', __('crm.tour.accepted'));

        $this->assertSame('accepted', $booking->refresh()->status);
        $this->assertSame(CaseStatus::Booked, $case->refresh()->status);
        $this->assertTrue($case->activities()->where('type', ActivityType::Note->value)->where('body', 'like', '%Tour Guide%')->exists());
        Event::assertDispatched(BookingStatusChanged::class, fn ($e) => $e->booking->id === $booking->id && $e->status === 'accepted');
    }

    public function test_lost_on_a_request_must_use_the_decline_form(): void
    {
        $booking = $this->booking('pending', 10);
        $case = $this->caseOf($booking);

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.status', $case), ['status' => 'lost', 'lost_reason' => 'No time'])
            ->assertSessionHas('crm_error', __('crm.tour.errors.decline_with_form'));

        $this->assertSame('pending', $booking->refresh()->status);
        $this->assertSame(CaseStatus::OfferSent, $case->refresh()->status, 'rolled back');

        $this->get(route('backoffice.sales.cases.show', $case))->assertOk()
            ->assertSee(route('booking.reject', $booking->token), false)
            ->assertSee(__('crm.tour.accept_for_guide'));
    }

    public function test_lost_on_an_accepted_tour_is_a_guest_cancellation(): void
    {
        $booking = $this->booking('accepted', 10);
        $case = $this->caseOf($booking);
        $this->assertSame(CaseStatus::Booked, $case->status);

        app(CaseWorkflow::class)->changeStatus($case, CaseStatus::Lost, $this->employee(), 'Guest fell ill');

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('guest', $booking->cancelled_by);
        $this->assertSame('Guest fell ill', $booking->additional_information);
        Event::assertDispatched(BookingStatusChanged::class, fn ($e) => $e->status === 'cancelled');
    }

    public function test_declined_request_is_lost_with_the_table_status_and_asks_to_call_the_guest(): void
    {
        $booking = $this->booking('pending', 10);
        $case = $this->caseOf($booking);

        $booking->forceFill(['status' => 'rejected'])->save();
        $case->refresh();

        $this->assertSame(CaseStatus::Lost, $case->status);
        $this->assertSame(__('crm.tour.ended.declined'), $case->lost_reason);
        $task = app(CaseWorkflow::class)->nextTask($case);
        $this->assertSame(TourCaseRules::TASK_CALL_GUEST, $task->key);
        $this->assertTrue($task->immediate);

        // The Lost case shows the call on its page and on To do today until it is done.
        $employee = $this->employee();
        $this->actingAs($employee, 'employees')
            ->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSee(__('crm.task.call_guest.text'));
        $this->get(route('backoffice.sales.today'))->assertOk()->assertSee($case->case_number);

        $this->post(route('backoffice.sales.cases.task-done', [$case, TourCaseRules::TASK_CALL_GUEST]))->assertRedirect();
        $this->get(route('backoffice.sales.today'))->assertOk()->assertDontSee($case->case_number);
    }

    public function test_panel_shows_the_booking_status_and_commission_in_the_admin_language(): void
    {
        $booking = $this->booking('pending', 10);
        $case = $this->caseOf($booking);
        $case->forceFill(['language' => 'en'])->save();

        $this->actingAs($this->employee(), 'employees')
            ->withSession(['locale' => 'de'])
            ->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSee(__('admin.guiding_booking_status.pending', [], 'de'))
            ->assertSee('34,00 €');
    }

    public function test_expired_request_is_lost_as_expired(): void
    {
        $booking = $this->booking('pending', 10);
        $booking->forceFill(['status' => 'expired'])->save();

        $this->assertSame(__('crm.tour.ended.expired'), $this->caseOf($booking)->lost_reason);
    }

    public function test_daily_check_completes_a_travelled_tour_and_closing_marks_it_paid(): void
    {
        $booking = $this->booking('accepted', 10);
        $case = $this->caseOf($booking);
        $this->assertSame(CaseStatus::Booked, $case->status);

        // The tour took place yesterday.
        $date = now()->subDay()->toDateString();
        CalendarSchedule::query()->whereKey($booking->blocked_event_id)->update(['date' => $date]);
        $booking->forceFill(['book_date' => $date])->saveQuietly();
        $case->forceFill(['travel_to' => $date])->save();

        $this->artisan('crm:daily')->assertSuccessful();
        $case->refresh();
        $this->assertSame(CaseStatus::Completed, $case->status);
        $this->assertSame(Carbon::tomorrow()->toDateString(), $case->follow_up_date->toDateString());
        $task = app(CaseWorkflow::class)->nextTask($case);
        $this->assertSame('create_invoice', $task->key);
        $this->assertStringContainsString('34,00', $task->text, 'the invoice task names the commission');

        app(CaseWorkflow::class)->changeStatus($case, CaseStatus::Closed, $this->employee());
        $this->assertTrue((bool) $booking->refresh()->is_paid);
        $this->assertSame(CaseStatus::Closed, $case->refresh()->status);

        // Saving the booking again keeps the case Closed.
        $booking->forceFill(['additional_information' => 'note'])->save();
        $this->assertSame(CaseStatus::Closed, $case->refresh()->status);
    }

    public function test_edit_guests_and_price_inside_the_case_recalculates_the_commission(): void
    {
        $booking = $this->booking('accepted', 10);
        $case = $this->caseOf($booking);

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.tour.update', $case), ['guests' => 3, 'price' => 500])
            ->assertSessionHas('crm_notice', __('crm.tour.edit.saved'));

        $booking->refresh();
        $this->assertSame(3, (int) $booking->count_of_users);
        $this->assertEquals(500, (float) $booking->price);
        $this->assertEquals(app(HelperService::class)->calculateRates(500), (float) $booking->cag_percent);
        $this->assertSame(3, $case->refresh()->guests, 'the sync copies the change');
        $this->assertTrue($case->activities()->where('type', ActivityType::Note->value)->where('body', 'like', '%2 → 3%')->exists());
    }

    public function test_date_of_an_accepted_tour_cannot_be_changed_in_the_case(): void
    {
        $booking = $this->booking('accepted', 10);
        $case = $this->caseOf($booking);

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.tour.update', $case), ['guests' => 2, 'price' => 340, 'date' => now()->addDays(20)->toDateString()])
            ->assertSessionHas('crm_error', __('crm.tour.errors.not_reschedulable'));
    }

    public function test_panel_shows_the_price_breakdown_with_extras_commission_and_guide_share(): void
    {
        $booking = $this->booking('pending', 10, [
            'price' => 400,              // checkout stores tour + extras in price
            'total_extra_price' => 100,
            'cag_percent' => 40,
            'extras' => serialize([['extra_name' => 'Rod rental', 'extra_quantity' => 2, 'extra_total_price' => 100]]),
        ]);
        $case = $this->caseOf($booking);

        $this->actingAs($this->employee(), 'employees')
            ->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSee(__('crm.tour.breakdown.heading'))
            ->assertSee('Rod rental · 2 ×')
            ->assertSee('400,00 €')   // total: tour 300 + extras 100
            ->assertSee('30,00 €')    // the tour's share of the 40 € commission (10 %)
            ->assertSee('10,00 €')    // the extra's share
            ->assertSee('360,00 €');  // guide share
    }

    private function booking(string $status, int $daysAhead, array $extra = []): Booking
    {
        $guide = User::factory()->create(['is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED, 'language' => 'en', 'firstname' => 'Tour', 'lastname' => 'Guide']);
        $tour = new Guiding;
        $tour->forceFill([
            'title' => 'CRM tour '.uniqid(),
            'slug' => 'crm-tour-'.uniqid(),
            'location' => 'Hamburg, Germany',
            'status' => 1,
            'max_guests' => 4,
            'duration' => 6,
            'duration_type' => 'hours',
            'price' => 340,
            'price_type' => 'per_tour',
            'fishing_type_id' => FishingType::query()->value('id'),
            'user_id' => $guide->id,
        ])->save();

        $date = now()->addDays($daysAhead)->toDateString();
        $schedule = CalendarSchedule::create(['type' => 'tour_request', 'date' => $date, 'guiding_id' => $tour->id, 'user_id' => $guide->id]);

        $booking = new Booking;
        $booking->forceFill(array_merge([
            'guiding_id' => $tour->id,
            'blocked_event_id' => $schedule->id,
            'status' => $status,
            'token' => 'crm-'.uniqid(),
            'is_guest' => true,
            'user_id' => 999999,
            'email' => 'crm-guest-'.uniqid().'@example.com',
            'phone' => '151 2345 6789',
            'phone_country_code' => '+49',
            'count_of_users' => 2,
            'price' => 340,
            'cag_percent' => 34,
            'book_date' => $date,
            'expires_at' => now()->addHours(18),
        ], $extra))->save();
        $schedule->update(['booking_id' => $booking->id]);

        return $booking->fresh();
    }

    private function caseOf(Booking $booking): CrmCase
    {
        return CrmCase::query()->where('source_type', BookingCaseSource::SOURCE_TYPE)->where('source_id', $booking->id)->firstOrFail();
    }
}
