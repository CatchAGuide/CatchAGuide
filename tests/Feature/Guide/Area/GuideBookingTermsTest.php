<?php

namespace Tests\Feature\Guide\Area;

use App\Enums\BookingTermsMode;
use App\Enums\GuideStatus;
use App\Events\BookingStatusChanged;
use App\Http\Livewire\Guide\BookingTerms;
use App\Listeners\SnapshotBookingTerms;
use App\Models\Booking;
use App\Models\FishingType;
use App\Models\GuideBookingTerms;
use App\Models\Guiding;
use App\Models\User;
use App\Services\Guide\BookingTerms\BookingTermsResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

/** Guide Area › Booking terms (/guide/booking-terms, Trello #1024). */
class GuideBookingTermsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost', 'guide_area.enabled' => true]);
        URL::forceRootUrl('http://localhost');
    }

    private function guide(): User
    {
        $guide = User::factory()->create([
            'firstname' => 'Lars',
            'lastname' => 'Petersen',
            'is_guide' => 1,
            'guide_status' => GuideStatus::VERIFIED,
            'language' => 'en',
        ]);
        $guide->forceFill([
            'guide_area_beta' => true,
            'bar_allowed' => true,
            'banktransfer_allowed' => false,
            'paypal_allowed' => false,
            'banktransferdetails' => 'Sparkasse DE89 3704 0044 0532 0130 00',
        ])->save();

        return $guide->fresh();
    }

    private function customTerms($test)
    {
        return $test
            ->set('paymentMode', 'custom')
            ->set('depositPercent', '50')
            ->set('depositDueDays', '3')
            ->set('balanceDueDays', '14')
            ->set('cancellationMode', 'custom')
            ->set('tiers', [['days' => '30', 'retain' => '0'], ['days' => '7', 'retain' => '50']])
            ->set('lastRetain', '100');
    }

    public function test_the_page_opens_with_the_standard_preselected(): void
    {
        $guide = $this->guide();

        $html = $this->actingAs($guide)
            ->get(route('guide.area.booking-terms'))
            ->assertOk()
            ->assertSee(__('guide_area.booking_terms.title'))
            ->assertSee(__('guide_area.booking_terms.cancellation.guide_cancels_title'))
            ->getContent();

        // Sidebar item under My offers, with the NEW badge while it's new.
        $this->assertStringContainsString(route('guide.area.booking-terms'), $html);
        $this->assertStringContainsString('ga-sidebar__badge--new', $html);

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->assertSet('paymentMode', 'cag_standard')
            ->assertSet('cancellationMode', 'cag_standard')
            // Own values prefilled with the standard for the first switch.
            ->assertSet('depositPercent', '30')
            ->assertSet('depositDueDays', '7')
            ->assertSet('balanceDueDays', '0')
            ->assertSet('tiers', [['days' => '7', 'retain' => '0']])
            ->assertSet('lastRetain', '100')
            // Existing payment methods carried over; IBAN pulled from the old free text.
            ->assertSet('barAllowed', true)
            ->assertSet('bankIban', 'DE89 3704 0044 0532 0130 00');
    }

    public function test_the_new_badge_goes_away_after_its_date(): void
    {
        config(['booking_terms.nav_new_until' => now()->subDay()->toDateString()]);

        $this->actingAs($this->guide())
            ->get(route('guide.area.booking-terms'))
            ->assertOk()
            ->assertDontSee('ga-sidebar__badge--new', false);
    }

    public function test_non_guides_cannot_open_the_page(): void
    {
        $user = User::factory()->create(['is_guide' => 0]);

        $this->actingAs($user)->get(route('guide.area.booking-terms'))->assertRedirect(route('profile.becomeguide'));
    }

    public function test_saving_own_terms_stores_them_and_the_resolver_uses_them(): void
    {
        $guide = $this->guide();

        $this->customTerms(Livewire::actingAs($guide)->test(BookingTerms::class))
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('guide-area-toast')
            ->assertDispatched('booking-terms-saved');

        $row = GuideBookingTerms::where('user_id', $guide->id)->firstOrFail();
        $this->assertSame(BookingTermsMode::Custom, $row->payment_terms_mode);
        $this->assertSame(50, $row->deposit_percent);

        $this->assertSame(
            [[1, 30, 0], [2, 7, 50], [3, null, 100]],
            DB::table('guide_cancellation_tiers')->where('user_id', $guide->id)->orderBy('position')->get()
                ->map(fn ($t) => [(int) $t->position, $t->more_than_days_before === null ? null : (int) $t->more_than_days_before, (int) $t->retain_percent])->all()
        );

        $terms = app(BookingTermsResolver::class)->effective($guide->fresh());
        $this->assertSame(50, $terms->depositPercent);
        $this->assertSame(3, $terms->depositDueDaysAfterConfirmation);
        $this->assertSame(14, $terms->balanceDueDaysBeforeTour);
        $this->assertSame(50, $terms->retainPercentFor(10));
        $this->assertSame(100, $terms->retainPercentFor(7));
    }

    public function test_switching_back_to_the_standard_keeps_own_values(): void
    {
        $guide = $this->guide();
        $this->customTerms(Livewire::actingAs($guide)->test(BookingTerms::class))->call('save')->assertHasNoErrors();

        Livewire::actingAs($guide->fresh())
            ->test(BookingTerms::class)
            ->set('paymentMode', 'cag_standard')
            ->set('cancellationMode', 'cag_standard')
            ->call('save')
            ->assertHasNoErrors();

        $terms = app(BookingTermsResolver::class)->effective($guide->fresh());
        $this->assertSame(30, $terms->depositPercent);
        $this->assertSame(BookingTermsMode::Standard, $terms->cancellationTermsMode);

        // Switching to own terms again brings the stored values back.
        Livewire::actingAs($guide->fresh())
            ->test(BookingTerms::class)
            ->assertSet('depositPercent', '50')
            ->assertSet('balanceDueDays', '14')
            ->assertSet('tiers', [['days' => '30', 'retain' => '0'], ['days' => '7', 'retain' => '50']]);
    }

    public function test_steps_can_be_added_up_to_four_and_removed_down_to_two(): void
    {
        $component = Livewire::actingAs($this->guide())
            ->test(BookingTerms::class)
            ->set('cancellationMode', 'custom')
            ->set('tiers', [['days' => '30', 'retain' => '20']])
            ->call('addTier')
            // Half the days of the step above, same share kept.
            ->assertSet('tiers', [['days' => '30', 'retain' => '20'], ['days' => '15', 'retain' => '20']])
            ->call('addTier')
            ->assertSet('tiers.2', ['days' => '7', 'retain' => '20'])
            ->call('addTier')
            ->assertCount('tiers', 3)
            ->assertDontSee('+ '.__('guide_area.booking_terms.cancellation.add_step'));

        $component->call('removeTier', 0)->call('removeTier', 0)->call('removeTier', 0)
            ->assertSet('tiers', [['days' => '7', 'retain' => '20']]);
    }

    public function test_day_values_must_decrease_and_shares_must_not(): void
    {
        $guide = $this->guide();

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('cancellationMode', 'custom')
            ->set('tiers', [['days' => '14', 'retain' => '0'], ['days' => '14', 'retain' => '50']])
            ->call('save')
            ->assertHasErrors(['tiers.1.days']);

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('cancellationMode', 'custom')
            ->set('tiers', [['days' => '30', 'retain' => '50'], ['days' => '14', 'retain' => '20']])
            ->set('lastRetain', '10')
            ->call('save')
            ->assertHasErrors(['tiers.1.retain', 'lastRetain']);

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('cancellationMode', 'custom')
            ->set('tiers', [['days' => '0', 'retain' => '15']])
            ->call('save')
            ->assertHasErrors(['tiers.0.days', 'tiers.0.retain']);

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('paymentMode', 'custom')
            ->set('depositPercent', '35')
            ->set('balanceDueDays', '5')
            ->call('save')
            ->assertHasErrors(['depositPercent', 'balanceDueDays']);

        $this->assertNull(GuideBookingTerms::where('user_id', $guide->id)->first());
    }

    public function test_own_values_are_not_checked_while_on_the_standard(): void
    {
        Livewire::actingAs($this->guide())
            ->test(BookingTerms::class)
            ->set('depositPercent', '35')
            ->set('tiers', [['days' => '1', 'retain' => '0'], ['days' => '5', 'retain' => '0']])
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_payment_methods_are_saved_here(): void
    {
        $guide = $this->guide();

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('barAllowed', true)
            ->set('bankAllowed', true)
            ->set('bankHolder', 'Lars Petersen')
            ->set('bankIban', 'de89370400440532013000')
            ->set('bankBic', 'cobadeffxxx')
            ->set('paypalAllowed', true)
            ->set('paypalDetails', 'paypal.me/larsfishing')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('bankIban', 'DE89 3704 0044 0532 0130 00')
            ->assertSet('legacyBankDetails', '');

        $guide->refresh();
        $this->assertTrue((bool) $guide->banktransfer_allowed);
        $this->assertSame('DE89370400440532013000', $guide->banktransfer_iban);
        $this->assertSame('COBADEFFXXX', $guide->banktransfer_bic);
        $this->assertSame('paypal.me/larsfishing', $guide->paypaldetails);
        // Free text kept in sync for the guest confirmation mail.
        $this->assertSame('Lars Petersen · IBAN DE89 3704 0044 0532 0130 00 · BIC COBADEFFXXX', $guide->banktransferdetails);
        // Stored encrypted, not in plain text.
        $this->assertNotSame('DE89370400440532013000', DB::table('users')->where('id', $guide->id)->value('banktransfer_iban'));

        // Unchecking a method keeps its details.
        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('paypalAllowed', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertFalse((bool) $guide->fresh()->paypal_allowed);
        $this->assertSame('paypal.me/larsfishing', $guide->fresh()->paypaldetails);
    }

    public function test_payment_method_validation(): void
    {
        $guide = $this->guide();

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('bankAllowed', true)
            ->set('bankIban', 'DE00 1234')
            ->set('paypalAllowed', true)
            ->set('paypalDetails', 'my paypal')
            ->call('save')
            ->assertHasErrors(['bankIban', 'paypalDetails']);

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('barAllowed', false)
            ->call('save')
            ->assertHasErrors(['paymentMethods']);

        Livewire::actingAs($guide)
            ->test(BookingTerms::class)
            ->set('paypalAllowed', true)
            ->set('paypalDetails', 'lars@example.com')
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_the_payment_method_todo_links_to_this_page(): void
    {
        $guide = $this->guide();
        $guide->forceFill(['bar_allowed' => false])->save();

        $this->actingAs($guide)
            ->get(route('guide.area.todos'))
            ->assertOk()
            ->assertSee(route('guide.area.booking-terms').'#ga-pay-title', false);
    }

    public function test_confirming_a_booking_stores_a_snapshot_of_the_terms(): void
    {
        $this->assertContains(SnapshotBookingTerms::class, Event::getRawListeners()[BookingStatusChanged::class] ?? []);

        $guide = $this->guide();
        $this->customTerms(Livewire::actingAs($guide)->test(BookingTerms::class))->call('save')->assertHasNoErrors();

        $tour = new Guiding;
        $tour->forceFill([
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
        ])->save();

        $booking = new Booking;
        $booking->forceFill([
            'guiding_id' => $tour->id,
            'status' => 'accepted',
            'token' => 'terms-'.uniqid(),
            'is_guest' => true,
            'user_id' => 999999,
            'email' => 'guest-'.uniqid().'@example.com',
            'count_of_users' => 2,
            'price' => 340,
            'cag_percent' => 34,
            'book_date' => now()->addDays(20)->toDateString(),
        ])->save();

        $listener = app(SnapshotBookingTerms::class);
        $listener->handle(new BookingStatusChanged($booking->fresh(), 'accepted'));

        $snapshot = $booking->fresh()->booking_terms;
        $this->assertSame(50, $snapshot['deposit_percent']);
        $this->assertSame('custom', $snapshot['cancellation_terms_mode']);
        $this->assertSame(['cash'], $snapshot['payment_methods']);
        $this->assertArrayNotHasKey('iban', $snapshot);

        // A later change by the guide doesn't touch the confirmed booking.
        GuideBookingTerms::where('user_id', $guide->id)->update(['deposit_percent' => 100]);
        $listener->handle(new BookingStatusChanged($booking->fresh(), 'accepted'));
        $this->assertSame(50, $booking->fresh()->booking_terms['deposit_percent']);

        // Other status changes don't create one.
        $other = $booking->replicate(['booking_terms']);
        $other->token = 'terms-'.uniqid();
        $other->booking_terms = null;
        $other->save();
        $listener->handle(new BookingStatusChanged($other, 'rejected'));
        $this->assertNull($other->fresh()->booking_terms);
    }
}
