<?php

namespace Tests\Unit\Guiding;

use App\Enums\BookingTermsMode;
use App\Presenters\Guiding\TourPaymentTermsPresenter;
use App\Services\Guide\BookingTerms\EffectiveBookingTerms;
use Tests\TestCase;

class TourPaymentTermsPresenterTest extends TestCase
{
    private function terms(
        int $deposit = 30,
        int $depositDue = 7,
        int $balanceDue = 0,
        array $tiers = [
            ['more_than_days_before' => 7, 'retain_percent' => 0],
            ['more_than_days_before' => null, 'retain_percent' => 100],
        ],
        array $methods = [EffectiveBookingTerms::METHOD_CASH, EffectiveBookingTerms::METHOD_BANK_TRANSFER],
    ): EffectiveBookingTerms {
        return new EffectiveBookingTerms(
            paymentTermsMode: BookingTermsMode::Standard,
            depositPercent: $deposit,
            depositDueDaysAfterConfirmation: $depositDue,
            balanceDueDaysBeforeTour: $balanceDue,
            cancellationTermsMode: BookingTermsMode::Standard,
            cancellationTiers: $tiers,
            paymentMethods: $methods,
        );
    }

    public function test_standard_terms_match_the_payment_card(): void
    {
        app()->setLocale('en');

        $card = (new TourPaymentTermsPresenter)->present($this->terms());

        $this->assertSame([
            'Send your booking request',
            'Deposit: 30 %',
            'Remaining balance: 70 %',
        ], array_column($card['steps'], 'title'));
        $this->assertSame('Nothing to pay now. Once the guide confirms your date, you pay them directly.', $card['steps'][0]['text']);
        $this->assertSame('Within 7 days after the guide confirms', $card['steps'][1]['text']);
        $this->assertSame('On the day of the tour', $card['steps'][2]['text']);
        $this->assertSame([1, 2, 3], array_column($card['steps'], 'number'));
        $this->assertSame([
            ['outcome' => 'Full refund', 'when' => 'More than 7 days before the tour'],
            ['outcome' => 'Deposit is kept', 'when' => '7 days or less before, or no-show'],
        ], $card['cancellation_rows']);
        $this->assertSame(
            'If the guide has to cancel (e.g. weather or water conditions), you get your money back in full or choose a new date.',
            $card['guide_cancels_note'],
        );
        $this->assertSame(['Cash on site', 'Bank transfer'], array_column($card['methods'], 'label'));
        $this->assertSame(['far fa-money-bill-alt', 'fas fa-university'], array_column($card['methods'], 'icon'));
    }

    public function test_full_deposit_drops_the_remaining_balance_step(): void
    {
        app()->setLocale('en');

        $card = (new TourPaymentTermsPresenter)->present($this->terms(deposit: 100, depositDue: 3, balanceDue: 14));

        $this->assertSame(['Send your booking request', 'Deposit: 100 %'], array_column($card['steps'], 'title'));
        $this->assertSame('Within 3 days after the guide confirms', $card['steps'][1]['text']);
    }

    public function test_custom_balance_and_middle_cancellation_step(): void
    {
        app()->setLocale('en');

        $card = (new TourPaymentTermsPresenter)->present($this->terms(
            deposit: 40,
            depositDue: 14,
            balanceDue: 14,
            tiers: [
                ['more_than_days_before' => 30, 'retain_percent' => 0],
                ['more_than_days_before' => 7, 'retain_percent' => 50],
                ['more_than_days_before' => null, 'retain_percent' => 100],
            ],
            methods: [EffectiveBookingTerms::METHOD_PAYPAL],
        ));

        $this->assertSame('Remaining balance: 60 %', $card['steps'][2]['title']);
        $this->assertSame('14 days before the tour', $card['steps'][2]['text']);
        $this->assertSame('Within 14 days after the guide confirms', $card['steps'][1]['text']);
        $this->assertSame([
            ['outcome' => 'Full refund', 'when' => 'More than 30 days before the tour'],
            ['outcome' => '50 % is kept', 'when' => 'More than 7 days before the tour'],
            ['outcome' => 'Deposit is kept', 'when' => '7 days or less before, or no-show'],
        ], $card['cancellation_rows']);
        $this->assertSame(['PayPal'], array_column($card['methods'], 'label'));
    }

    public function test_german_copy_uses_the_same_terms(): void
    {
        app()->setLocale('de');

        $card = (new TourPaymentTermsPresenter)->present($this->terms());

        $this->assertSame('Anzahlung: 30 %', $card['steps'][1]['title']);
        $this->assertSame('Restbetrag: 70 %', $card['steps'][2]['title']);
        $this->assertSame('Innerhalb von 7 Tagen, nachdem der Guide bestätigt', $card['steps'][1]['text']);
        $this->assertSame('Am Tag der Tour', $card['steps'][2]['text']);
        $this->assertSame('Volle Erstattung', $card['cancellation_rows'][0]['outcome']);
        $this->assertSame('Mehr als 7 Tage vor der Tour', $card['cancellation_rows'][0]['when']);
        $this->assertSame('7 Tage oder weniger vorher oder bei Nichterscheinen', $card['cancellation_rows'][1]['when']);
        $this->assertSame(['Bar vor Ort', 'Banküberweisung'], array_column($card['methods'], 'label'));
    }

    public function test_partial_renders_the_card_and_hides_pay_row_without_methods(): void
    {
        app()->setLocale('en');
        $presenter = new TourPaymentTermsPresenter;

        $html = view('pages.guidings.partials.tour-payment', [
            'paymentTerms' => $presenter->present($this->terms()),
        ])->render();

        $this->assertStringContainsString('tour-payment__steps', $html);
        $this->assertStringContainsString('tour-payment__rules', $html);
        $this->assertStringContainsString('tour-payment__pay', $html);
        $this->assertStringContainsString('How you can pay', $html);
        $this->assertStringContainsString('Deposit: 30 %', $html);
        $this->assertStringContainsString('Cash on site', $html);

        $empty = view('pages.guidings.partials.tour-payment', [
            'paymentTerms' => $presenter->present($this->terms(methods: [])),
        ])->render();

        $this->assertStringNotContainsString('tour-payment__pay', $empty);
        $this->assertStringContainsString('When you pay', $empty);
    }
}
