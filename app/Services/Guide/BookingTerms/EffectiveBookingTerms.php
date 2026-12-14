<?php

namespace App\Services\Guide\BookingTerms;

use App\Enums\BookingTermsMode;

/**
 * The booking terms that actually apply to a guide (Trello #1024): own terms where the guide set
 * them, the Catch A Guide standard otherwise. Built by BookingTermsResolver; stored on a booking as
 * toArray() when the guide confirms it.
 */
final class EffectiveBookingTerms
{
    public const METHOD_CASH = 'cash';
    public const METHOD_BANK_TRANSFER = 'bank_transfer';
    public const METHOD_PAYPAL = 'paypal';

    /**
     * @param  list<array{more_than_days_before: ?int, retain_percent: int}>  $cancellationTiers  earliest first, last one null
     * @param  list<string>  $paymentMethods  METHOD_* the guide accepts
     */
    public function __construct(
        public readonly BookingTermsMode $paymentTermsMode,
        public readonly int $depositPercent,
        public readonly int $depositDueDaysAfterConfirmation,
        public readonly int $balanceDueDaysBeforeTour,
        public readonly BookingTermsMode $cancellationTermsMode,
        public readonly array $cancellationTiers,
        public readonly array $paymentMethods,
    ) {}

    /**
     * Share of the amount already paid the guide keeps when the guest cancels $daysBefore days
     * before the tour: the first step whose "more than" value is below $daysBefore, otherwise
     * the last step.
     */
    public function retainPercentFor(int $daysBefore): int
    {
        foreach ($this->cancellationTiers as $tier) {
            if ($tier['more_than_days_before'] !== null && $daysBefore > $tier['more_than_days_before']) {
                return $tier['retain_percent'];
            }
        }

        return $this->retainPercentForNoShow();
    }

    /** A no-show always uses the last step. */
    public function retainPercentForNoShow(): int
    {
        $last = $this->cancellationTiers[array_key_last($this->cancellationTiers)] ?? null;

        return (int) ($last['retain_percent'] ?? 100);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'payment_terms_mode' => $this->paymentTermsMode->value,
            'deposit_percent' => $this->depositPercent,
            'deposit_due_days_after_confirmation' => $this->depositDueDaysAfterConfirmation,
            'balance_due_days_before_tour' => $this->balanceDueDaysBeforeTour,
            'cancellation_terms_mode' => $this->cancellationTermsMode->value,
            'cancellation_tiers' => $this->cancellationTiers,
            'payment_methods' => $this->paymentMethods,
        ];
    }
}
