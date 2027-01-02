<?php

namespace Tests\Unit\Guide;

use App\Enums\BookingTermsMode;
use App\Models\GuideBookingTerms;
use App\Models\GuideCancellationTier;
use App\Models\User;
use App\Services\Guide\BookingTerms\BookingTermsResolver;
use App\Services\Guide\BookingTerms\EffectiveBookingTerms;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/** Trello #1024: which booking terms apply to a guide, and the cancellation lookup. */
class BookingTermsResolverTest extends TestCase
{
    private function guide(?GuideBookingTerms $terms = null, array $tiers = [], array $methods = []): User
    {
        $guide = new User;
        $guide->forceFill([
            'bar_allowed' => in_array('cash', $methods, true),
            'banktransfer_allowed' => in_array('bank_transfer', $methods, true),
            'paypal_allowed' => in_array('paypal', $methods, true),
        ]);
        $guide->setRelation('bookingTerms', $terms);
        $guide->setRelation('cancellationTiers', new Collection(array_map(
            fn (array $tier, int $i) => new GuideCancellationTier(['position' => $i + 1, 'more_than_days_before' => $tier[0], 'retain_percent' => $tier[1]]),
            $tiers,
            array_keys($tiers),
        )));

        return $guide;
    }

    private function terms(string $payment, string $cancellation, array $values = []): GuideBookingTerms
    {
        return new GuideBookingTerms(array_merge([
            'payment_terms_mode' => $payment,
            'cancellation_terms_mode' => $cancellation,
        ], $values));
    }

    public function test_a_guide_without_own_terms_gets_the_standard(): void
    {
        $terms = (new BookingTermsResolver)->effective($this->guide(methods: ['cash', 'paypal']));

        $this->assertSame(BookingTermsMode::Standard, $terms->paymentTermsMode);
        $this->assertSame(30, $terms->depositPercent);
        $this->assertSame(7, $terms->depositDueDaysAfterConfirmation);
        $this->assertSame(0, $terms->balanceDueDaysBeforeTour);
        $this->assertSame(BookingTermsMode::Standard, $terms->cancellationTermsMode);
        $this->assertSame([
            ['more_than_days_before' => 7, 'retain_percent' => 0],
            ['more_than_days_before' => null, 'retain_percent' => 100],
        ], $terms->cancellationTiers);
        $this->assertSame([EffectiveBookingTerms::METHOD_CASH, EffectiveBookingTerms::METHOD_PAYPAL], $terms->paymentMethods);
    }

    public function test_the_standard_comes_from_config(): void
    {
        config(['booking_terms.standard.deposit_percent' => 50]);

        $this->assertSame(50, (new BookingTermsResolver)->effective($this->guide())->depositPercent);
    }

    public function test_custom_terms_are_used_where_set_and_the_standard_elsewhere(): void
    {
        $guide = $this->guide(
            $this->terms('custom', 'cag_standard', ['deposit_percent' => 100, 'deposit_due_days_after_confirmation' => 3, 'balance_due_days_before_tour' => 14]),
            [[30, 0], [null, 100]],
        );

        $terms = (new BookingTermsResolver)->effective($guide);

        $this->assertSame(BookingTermsMode::Custom, $terms->paymentTermsMode);
        $this->assertSame(100, $terms->depositPercent);
        $this->assertSame(3, $terms->depositDueDaysAfterConfirmation);
        $this->assertSame(14, $terms->balanceDueDaysBeforeTour);
        // Own steps are stored but the card is on the standard: ignored.
        $this->assertSame(BookingTermsMode::Standard, $terms->cancellationTermsMode);
        $this->assertSame(7, $terms->cancellationTiers[0]['more_than_days_before']);
    }

    public function test_own_values_are_ignored_while_payment_is_on_the_standard(): void
    {
        $guide = $this->guide(
            $this->terms('cag_standard', 'custom', ['deposit_percent' => 100, 'deposit_due_days_after_confirmation' => 3, 'balance_due_days_before_tour' => 30]),
            [[60, 0], [30, 30], [14, 50], [null, 100]],
        );

        $terms = (new BookingTermsResolver)->effective($guide);

        $this->assertSame(30, $terms->depositPercent);
        $this->assertSame(BookingTermsMode::Custom, $terms->cancellationTermsMode);
        $this->assertCount(4, $terms->cancellationTiers);
    }

    public function test_custom_cancellation_without_valid_steps_falls_back_to_the_standard(): void
    {
        $terms = (new BookingTermsResolver)->effective($this->guide($this->terms('cag_standard', 'custom'), [[null, 50]]));

        $this->assertSame(BookingTermsMode::Standard, $terms->cancellationTermsMode);
        $this->assertCount(2, $terms->cancellationTiers);
    }

    public function test_cancellation_lookup_at_the_step_boundaries(): void
    {
        $terms = (new BookingTermsResolver)->effective($this->guide($this->terms('cag_standard', 'custom'), [[60, 0], [30, 30], [14, 50], [null, 100]]));

        $this->assertSame(0, $terms->retainPercentFor(90));
        $this->assertSame(0, $terms->retainPercentFor(61));
        $this->assertSame(30, $terms->retainPercentFor(60)); // "more than 60" no longer applies
        $this->assertSame(30, $terms->retainPercentFor(31));
        $this->assertSame(50, $terms->retainPercentFor(30));
        $this->assertSame(50, $terms->retainPercentFor(15));
        $this->assertSame(100, $terms->retainPercentFor(14));
        $this->assertSame(100, $terms->retainPercentFor(0));
        $this->assertSame(100, $terms->retainPercentForNoShow());
    }

    public function test_standard_lookup_matches_the_spec_example(): void
    {
        $terms = (new BookingTermsResolver)->effective($this->guide());

        // 555 € tour, 166.50 € deposit paid: 10 days before → full refund; 5 days before → guide keeps it.
        $this->assertSame(0, $terms->retainPercentFor(10));
        $this->assertSame(0, $terms->retainPercentFor(8));
        $this->assertSame(100, $terms->retainPercentFor(7));
        $this->assertSame(100, $terms->retainPercentFor(5));
    }

    public function test_to_array_is_the_snapshot_shape(): void
    {
        $array = (new BookingTermsResolver)->effective($this->guide(methods: ['bank_transfer']))->toArray();

        $this->assertSame(['payment_terms_mode', 'deposit_percent', 'deposit_due_days_after_confirmation', 'balance_due_days_before_tour', 'cancellation_terms_mode', 'cancellation_tiers', 'payment_methods'], array_keys($array));
        $this->assertSame(['bank_transfer'], $array['payment_methods']);
    }
}
