<?php

namespace Tests\Feature\Guide\Area;

use App\Enums\BookingStatus;
use App\Enums\GuideStatus;
use App\Enums\VoucherDesign;
use App\Events\BookingStatusChanged;
use App\Http\Livewire\Guide\Bookings;
use App\Models\Booking;
use App\Models\BookingStatusChange;
use App\Models\CalendarSchedule;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Presenters\Booking\GuideBookingPresenter;
use App\Services\Guide\Area\GuideBookingActionException;
use App\Services\Guide\Area\GuideBookingService;
use App\Services\Finance\ProvisionCalculator;
use Carbon\Carbon;
use App\Services\HelperService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Guide Area › Bookings (/guide/bookings): lists, tiles, accept / decline / cancel, deep links,
 * and the public availability rule "one booking per guide per day".
 */
class GuideBookingsTest extends TestCase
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
        $guide = User::factory()->create(['is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED, 'language' => 'en']);
        $guide->forceFill(['guide_area_beta' => true])->save();

        return $guide->fresh();
    }

    private function tour(User $guide, array $extra = []): Guiding
    {
        $guiding = new Guiding;
        $guiding->forceFill(array_merge([
            'title' => 'Zander by boat '.uniqid(),
            'slug' => 'zander-boat-'.uniqid(),
            'location' => 'Hamburg, Germany',
            'status' => 1,
            'max_guests' => 4,
            'duration' => 6,
            'duration_type' => 'hours',
            'price' => 340,
            'price_type' => 'per_tour',
            'fishing_type_id' => FishingType::query()->value('id'),
            'user_id' => $guide->id,
        ], $extra))->save();

        return $guiding;
    }

    private function booking(Guiding $tour, string $status, string $date, array $extra = []): Booking
    {
        $schedule = CalendarSchedule::create([
            'type' => 'tour_request',
            'date' => $date,
            'guiding_id' => $tour->id,
            'user_id' => $tour->user_id,
        ]);

        $booking = new Booking;
        $booking->forceFill(array_merge([
            'guiding_id' => $tour->id,
            'blocked_event_id' => $schedule->id,
            'status' => $status,
            'token' => 'gab-'.uniqid(),
            'is_guest' => true,
            'user_id' => 999999,
            'email' => 'guest-'.uniqid().'@example.com',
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

    private function day(int $daysAhead): string
    {
        return now()->addDays($daysAhead)->toDateString();
    }

    public function test_the_page_lists_only_the_guides_own_bookings_with_tiles(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $open = $this->booking($tour, 'pending', $this->day(10));
        $this->booking($tour, 'accepted', $this->day(20));
        $this->booking($tour, 'accepted', $this->day(-5));
        $this->booking($tour, 'rejected', $this->day(30));
        $other = $this->booking($this->tour($this->guide()), 'pending', $this->day(11));

        $component = Livewire::actingAs($guide)->test(Bookings::class)
            ->assertSee($tour->title)
            ->assertDontSee($other->guiding->title)
            ->assertSee(__('guide_area.bookings.contact_after_accept'));

        $counts = $component->viewData('counts');
        $this->assertSame(['all' => 4, 'open' => 1, 'confirmed' => 1, 'completed' => 1, 'closed' => 1], $counts);
        $this->assertCount(1, $component->viewData('openRequests'));
        $this->assertSame($open->id, $component->viewData('openRequests')->first()['id']);

        $component->call('setStatus', 'completed');
        $this->assertSame(['completed'], $component->viewData('bookings')->getCollection()->pluck('status')->all());
        // Clicking the selected tile again resets the filter.
        $component->call('setStatus', 'completed')->assertSet('status', 'all');
    }

    public function test_commission_rate_is_not_rounded_to_a_whole_number(): void
    {
        $guide = $this->guide();
        // 7.5% of 400 = 30: used to show as "8%".
        $booking = $this->booking($this->tour($guide), 'accepted', $this->day(10), ['price' => 400, 'cag_percent' => 30]);

        app()->setLocale('en');
        $item = app(GuideBookingPresenter::class)->present($booking->fresh());
        $this->assertSame(7.5, $item['commission_percent']);
        $this->assertSame('7.5', $item['commission_percent_label']);

        app()->setLocale('de');
        $this->assertSame('7,5', app(GuideBookingPresenter::class)->present($booking->fresh())['commission_percent_label']);
        app()->setLocale('en');
    }

    public function test_booking_details_show_an_arrangement_fee_without_meeting_point_or_status(): void
    {
        $guide = $this->guide();
        $this->booking($this->tour($guide), 'accepted', $this->day(10), ['price' => 400, 'cag_percent' => 30]);

        app()->setLocale('en');
        Livewire::actingAs($guide)->test(Bookings::class)
            ->assertSee(__('guide_area.bookings.d_arrangement_fee'))
            ->assertDontSee('Catch A Guide commission (')
            ->assertDontSee(__('guide_area.bookings.d_meeting_point'))
            ->assertDontSeeHtml('<dt>'.__('guide_area.bookings.d_status').'</dt>');
    }

    public function test_booking_id_is_the_booking_number_with_the_id_as_fallback(): void
    {
        config(['crm.enabled' => false]); // with the CRM on every booking gets a number
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $numbered = $this->booking($tour, 'accepted', $this->day(10), ['booking_number' => 'BK-2027-00042']);
        $unnumbered = $this->booking($tour, 'accepted', $this->day(12));

        // Trello #1000: the booking number once the CRM sets one, "#id" until then.
        $presenter = app(GuideBookingPresenter::class);
        $this->assertSame('BK-2027-00042', $presenter->present($numbered)['number']);
        $this->assertSame('#'.$unnumbered->id, $presenter->present($unnumbered)['number']);

        Livewire::actingAs($guide)->test(Bookings::class)
            ->assertSeeHtml('<dd>BK-2027-00042</dd>')
            ->assertSeeHtml('<dd>#'.$unnumbered->id.'</dd>')
            ->assertDontSeeHtml('<dd>#'.$numbered->id.'</dd>')
            ->set('search', 'BK-2027-00042')
            ->assertSeeHtml('<dd>BK-2027-00042</dd>')
            ->assertDontSeeHtml('<dd>#'.$unnumbered->id.'</dd>');
    }

    public function test_cancelled_and_declined_bookings_hide_the_guest_contact(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $presenter = app(GuideBookingPresenter::class);

        foreach (['cancelled', 'rejected'] as $status) {
            $item = $presenter->present($this->booking($tour, $status, $this->day(10), ['expires_at' => null]));
            $this->assertNull($item['guest']['email'], $status);
            $this->assertNull($item['guest']['phone'], $status);
            $this->assertSame(__('guide_area.bookings.contact_closed'), $item['guest']['contact_note'], $status);
        }

        $confirmed = $presenter->present($this->booking($tour, 'accepted', $this->day(12)));
        $this->assertNotNull($confirmed['guest']['email']);
    }

    public function test_tour_name_links_to_the_product_page(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $this->booking($tour, 'accepted', $this->day(10));

        Livewire::actingAs($guide)->test(Bookings::class)
            ->assertSeeHtml('class="ga-tour-link"')
            ->assertSeeHtml('href="'.e($tour->publicShowUrl()).'"');
    }

    public function test_fee_above_1500_defaults_to_three_percent(): void
    {
        // The default in config/cag.php (an .env PRICE_CAT_2_FEE overrides it; it used to say 0.003 = 0.3%).
        $this->assertStringContainsString("env('PRICE_CAT_2_FEE', 0.03)", file_get_contents(base_path('config/cag.php')));

        // Bookings from before the flat-fee cutoff (#1021) keep the tiers: 3 % above 1500, 7.5 % up to it.
        config(['cag.pricing.cat_2_fee' => 0.03, 'finance.flat_service_fee_from' => '2026-12-15', 'finance.service_fee_rate' => 0.10]);
        $before = Carbon::parse('2026-12-01');
        $this->assertEqualsWithDelta(60.0, app(ProvisionCalculator::class)->getProvisionAmount(2000, $before), 0.001);
        $this->assertEqualsWithDelta(30.0, app(ProvisionCalculator::class)->getProvisionAmount(400, $before), 0.001);

        // From the cutoff on, every price pays the flat rate.
        $this->assertEqualsWithDelta(200.0, app(ProvisionCalculator::class)->getProvisionAmount(2000, Carbon::parse('2026-12-15')), 0.001);
    }

    public function test_expired_requests_show_as_expired(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        // A row from before CRM step 1.6: the job stored `cancelled` with the expired reason.
        $old = $this->booking($tour, 'cancelled', $this->day(10), ['expires_at' => now()->subHour()]);
        $old->statusChanges()->create(['from_status' => 'pending', 'to_status' => 'cancelled', 'reason' => BookingStatusChange::REASON_EXPIRED]);
        // Since step 1.6 the job stores `expired`.
        $this->booking($tour, 'expired', $this->day(11), ['expires_at' => now()->subHour()]);

        $page = app(GuideBookingService::class)->paginate($guide, ['status' => 'closed']);
        $statuses = $page->getCollection()->map(fn (Booking $b) => BookingStatus::forBooking($b)->key())->all();

        $this->assertSame(['expired', 'expired'], $statuses);
    }

    public function test_a_pending_request_past_its_deadline_stays_open_until_the_expiry_job_runs(): void
    {
        // Trello #1029: staging runs no scheduler, so overdue rows stay `pending` there. The Guide
        // Area shows the stored status, like admin, instead of guessing "Expired" from the deadline.
        $guide = $this->guide();
        $overdue = $this->booking($this->tour($guide), 'pending', $this->day(12), ['expires_at' => now()->subDay()]);
        $service = app(GuideBookingService::class);

        $open = $service->paginate($guide, ['status' => 'open'])->getCollection();
        $this->assertSame([$overdue->id], $open->pluck('id')->all());
        $this->assertSame('open', \App\Enums\BookingStatus::forBooking($open->first())->key());
        $this->assertSame(0, $service->paginate($guide, ['status' => 'closed'])->total());
        $this->assertSame(1, $service->counts($guide)['open']);
        $this->assertSame(0, $service->counts($guide)['closed']);
        $this->assertSame(1, $service->openCount($guide));
        $this->assertSame([$overdue->id], $service->openRequests($guide)->pluck('id')->all());
    }

    public function test_accept_confirms_and_shows_the_guest_contact(): void
    {
        $guide = $this->guide();
        $booking = $this->booking($this->tour($guide), 'pending', $this->day(10));

        Livewire::actingAs($guide)->test(Bookings::class)
            ->call('accept', $booking->id)
            ->assertDispatched('guide-area-toast', message: __('guide_area.bookings.accepted'))
            // The sidebar badge updates without a reload.
            ->assertDispatched('guide-area-badges', fn ($name, $params) => ($params['badges']['bookings'] ?? null) === 0)
            ->assertSee('+49 151 2345 6789');

        $this->assertSame('accepted', $booking->fresh()->status);
        Event::assertDispatched(BookingStatusChanged::class, fn ($e) => $e->booking->id === $booking->id && $e->status === 'accepted');
    }

    public function test_accept_refuses_a_second_booking_on_the_same_day(): void
    {
        $guide = $this->guide();
        $date = $this->day(14);
        $this->booking($this->tour($guide), 'accepted', $date);
        $second = $this->booking($this->tour($guide), 'pending', $date);

        Livewire::actingAs($guide)->test(Bookings::class)
            ->call('accept', $second->id)
            ->assertDispatched('guide-area-toast', message: __('guide_area.bookings.errors.day_taken'), type: 'error');

        $this->assertSame('pending', $second->fresh()->status);
    }

    public function test_accept_still_works_after_the_deadline_until_the_expiry_job_runs(): void
    {
        $guide = $this->guide();
        $booking = $this->booking($this->tour($guide), 'pending', $this->day(10), ['expires_at' => now()->subMinute()]);

        app(GuideBookingService::class)->accept($booking);

        $this->assertSame('accepted', $booking->fresh()->status);
    }

    public function test_accept_refuses_a_request_the_expiry_job_cancelled(): void
    {
        $guide = $this->guide();
        $booking = $this->booking($this->tour($guide), 'cancelled', $this->day(10), ['expires_at' => now()->subHour()]);
        $booking->statusChanges()->create(['from_status' => 'pending', 'to_status' => 'cancelled', 'reason' => BookingStatusChange::REASON_EXPIRED]);

        try {
            app(GuideBookingService::class)->accept($booking);
            $this->fail('Expected the accept to be refused.');
        } catch (GuideBookingActionException $e) {
            $this->assertSame('expired', $e->reason);
        }
        $this->assertSame('cancelled', $booking->fresh()->status);
    }

    public function test_decline_forwards_to_the_existing_decline_page(): void
    {
        // Trello #999: no inline decline form; Decline opens the page the emailed link uses.
        $guide = $this->guide();
        $booking = $this->booking($this->tour($guide), 'pending', $this->day(10));
        $declineUrl = route('profile.guidebookings.reject', $booking->id);

        Livewire::actingAs($guide)->test(Bookings::class)
            ->assertSeeHtml('href="'.e($declineUrl).'"')
            ->assertDontSeeHtml('openDecline')
            ->assertDontSeeHtml('declineDates');

        $this->actingAs($guide)->get($declineUrl)->assertOk();
    }

    public function test_cancel_needs_a_reason_and_only_works_before_the_tour(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $booking = $this->booking($tour, 'accepted', $this->day(5));

        Livewire::actingAs($guide)->test(Bookings::class)
            ->call('openCancel', $booking->id)
            ->call('cancel')
            ->assertHasErrors('cancelReason')
            ->set('cancelReason', 'weather')
            ->call('cancel')
            ->assertHasNoErrors()
            ->assertDispatched('guide-area-toast', message: __('guide_area.bookings.cancelled'));

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('weather', $booking->cancel_reason);
        $this->assertSame('guide', $booking->cancelled_by);

        $past = $this->booking($tour, 'accepted', $this->day(-2));
        $this->expectException(GuideBookingActionException::class);
        app(GuideBookingService::class)->cancel($past, 'illness');
    }

    public function test_another_guides_booking_is_not_found(): void
    {
        $guide = $this->guide();
        $foreign = $this->booking($this->tour($this->guide()), 'pending', $this->day(10));

        Livewire::actingAs($guide)->test(Bookings::class)
            ->call('accept', $foreign->id)
            ->assertStatus(404);

        $this->assertSame('pending', $foreign->fresh()->status);
    }

    public function test_deep_link_opens_the_page_holding_the_booking(): void
    {
        $guide = $this->guide();
        $tour = $this->tour($guide);
        $target = $this->booking($tour, 'pending', $this->day(2));
        foreach (range(1, 12) as $i) {
            $this->booking($tour, 'accepted', $this->day(20 + $i));
        }

        $this->actingAs($guide)
            ->get(route('guide.area.bookings', ['booking' => $target->id]))
            ->assertOk()
            ->assertSee('id="booking-'.$target->id.'"', false);
    }

    public function test_old_decline_deep_link_redirects_to_the_decline_page(): void
    {
        $guide = $this->guide();
        $target = $this->booking($this->tour($guide), 'pending', $this->day(2));

        $this->actingAs($guide)
            ->get(route('guide.area.bookings', ['booking' => $target->id, 'decline' => 1]))
            ->assertRedirect(route('profile.guidebookings.reject', $target->id));
    }

    public function test_voucher_orders_moved_into_the_vouchers_tab(): void
    {
        $guide = $this->guide();

        $this->actingAs($guide)->get(route('guide.area.vouchers'))
            ->assertRedirect(route('guide.area.bookings', ['tab' => 'vouchers']));

        $this->actingAs($guide)->get(route('guide.area.bookings', ['tab' => 'vouchers']))
            ->assertOk()
            ->assertSee(__('guide_area.vouchers.search'));
    }

    public function test_open_rail_voucher_cancel_requires_modal_confirm(): void
    {
        $guide = $this->guide();
        $order = VoucherOrder::create([
            'voucher_code' => 'CAG-V-'.strtoupper(substr(md5(uniqid('', true)), 0, 6)),
            'status' => VoucherOrder::STATUS_BOOKED,
            'guiding_id' => 0,
            'guide_id' => $guide->id,
            'tour_title_snapshot' => 'Pike on the lake',
            'number_of_guests' => 2,
            'price_total' => 400,
            'currency' => 'EUR',
            'recipient_names' => 'Max',
            'buyer_first_name' => 'Bea',
            'buyer_last_name' => 'Buyer',
            'buyer_email' => 'open-rail-cancel@example.com',
            'buyer_phone_country_code' => '+49',
            'buyer_phone' => '151 2345678',
            'design_type' => VoucherDesign::GuideOwn,
            'language' => 'en',
            'voucher_language' => 'en',
            'valid_until' => now()->addYears(3)->endOfYear(),
        ]);

        Livewire::actingAs($guide)->test(Bookings::class)
            ->assertSeeHtml('wire:click="askCancelVoucher('.$order->id.')"')
            ->assertDontSee(__('guide_area.vouchers.cancel_title'))
            ->call('askCancelVoucher', $order->id)
            ->assertSet('confirmingCancelVoucher', $order->id)
            ->assertSee(__('guide_area.vouchers.cancel_title'))
            ->call('closeCancelVoucherConfirm')
            ->assertSet('confirmingCancelVoucher', null);

        $this->assertFalse((bool) $order->fresh()->is_cancelled);

        Livewire::actingAs($guide)->test(Bookings::class)
            ->call('askCancelVoucher', $order->id)
            ->call('confirmCancelVoucher')
            ->assertSet('confirmingCancelVoucher', null)
            ->assertDontSeeHtml('wire:click="askCancelVoucher('.$order->id.')"');

        $order->refresh();
        $this->assertTrue($order->is_cancelled);
        $this->assertSame(VoucherOrder::STATUS_LOST, $order->status);
    }

    public function test_one_booking_per_guide_per_day_on_the_public_calendar(): void
    {
        $guide = $this->guide();
        $boat = $this->tour($guide);
        $shore = $this->tour($guide);
        $date = $this->day(21);
        $booking = $this->booking($boat, 'accepted', $date);

        $this->assertTrue($shore->fresh()->isDateBlocked($date), 'a booking on another tour of the guide blocks the day');

        app(GuideBookingService::class)->cancel($booking, 'other');

        $this->assertFalse($shore->fresh()->isDateBlocked($date));
        $this->assertFalse($boat->fresh()->isDateBlocked($date), 'a cancelled booking releases the day');

        $this->booking($boat, 'rejected', $this->day(22));
        $this->assertTrue($boat->fresh()->isDateBlocked($this->day(22)), 'a declined request keeps its tour blocked');
    }
}
