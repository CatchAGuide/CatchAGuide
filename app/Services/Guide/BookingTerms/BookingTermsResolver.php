<?php

namespace App\Services\Guide\BookingTerms;

use App\Enums\BookingTermsMode;
use App\Models\GuideBookingTerms;
use App\Models\GuideCancellationTier;
use App\Models\User;

/**
 * The one place that answers "which booking terms apply to this guide" (Trello #1024, spec 6).
 * Tour page, booking request and e-mails read the terms through here, never the raw columns:
 * a card on the Catch A Guide standard ignores the guide's stored own values.
 */
class BookingTermsResolver
{
    public function effective(User $guide): EffectiveBookingTerms
    {
        $guide->loadMissing(['bookingTerms', 'cancellationTiers']);
        $terms = $guide->bookingTerms;
        $standard = $this->standard();

        $paymentMode = $terms?->payment_terms_mode ?? BookingTermsMode::Standard;
        $customPayment = $paymentMode === BookingTermsMode::Custom && $terms->deposit_percent !== null;

        $cancellationMode = $terms?->cancellation_terms_mode ?? BookingTermsMode::Standard;
        $tiers = $cancellationMode === BookingTermsMode::Custom ? $this->storedTiers($guide) : [];
        if (count($tiers) < 2) {
            // Custom without valid steps (should not happen) falls back to the standard.
            $cancellationMode = BookingTermsMode::Standard;
            $tiers = $standard['cancellation_tiers'];
        }

        return new EffectiveBookingTerms(
            paymentTermsMode: $customPayment ? BookingTermsMode::Custom : BookingTermsMode::Standard,
            depositPercent: $customPayment ? (int) $terms->deposit_percent : $standard['deposit_percent'],
            depositDueDaysAfterConfirmation: $customPayment
                ? (int) ($terms->deposit_due_days_after_confirmation ?? $standard['deposit_due_days_after_confirmation'])
                : $standard['deposit_due_days_after_confirmation'],
            balanceDueDaysBeforeTour: $customPayment
                ? (int) ($terms->balance_due_days_before_tour ?? $standard['balance_due_days_before_tour'])
                : $standard['balance_due_days_before_tour'],
            cancellationTermsMode: $cancellationMode,
            cancellationTiers: $tiers,
            paymentMethods: $this->paymentMethods($guide),
        );
    }

    /**
     * The Catch A Guide standard from config/booking_terms.php.
     *
     * @return array{deposit_percent: int, deposit_due_days_after_confirmation: int, balance_due_days_before_tour: int, cancellation_tiers: list<array{more_than_days_before: ?int, retain_percent: int}>}
     */
    public function standard(): array
    {
        $config = (array) config('booking_terms.standard', []);

        return [
            'deposit_percent' => (int) ($config['deposit_percent'] ?? 30),
            'deposit_due_days_after_confirmation' => (int) ($config['deposit_due_days_after_confirmation'] ?? 7),
            'balance_due_days_before_tour' => (int) ($config['balance_due_days_before_tour'] ?? 0),
            'cancellation_tiers' => $this->normalizeTiers((array) ($config['cancellation_tiers'] ?? [
                ['more_than_days_before' => 7, 'retain_percent' => 0],
                ['more_than_days_before' => null, 'retain_percent' => 100],
            ])),
        ];
    }

    /** @return list<array{more_than_days_before: ?int, retain_percent: int}> */
    private function storedTiers(User $guide): array
    {
        return $this->normalizeTiers($guide->cancellationTiers
            ->map(fn (GuideCancellationTier $tier) => [
                'more_than_days_before' => $tier->more_than_days_before,
                'retain_percent' => $tier->retain_percent,
            ])
            ->all());
    }

    /**
     * Earliest first, the last step without a day value.
     *
     * @param  array<int, array{more_than_days_before: mixed, retain_percent: mixed}>  $tiers
     * @return list<array{more_than_days_before: ?int, retain_percent: int}>
     */
    private function normalizeTiers(array $tiers): array
    {
        $tiers = array_values(array_map(fn (array $tier) => [
            'more_than_days_before' => isset($tier['more_than_days_before']) ? (int) $tier['more_than_days_before'] : null,
            'retain_percent' => (int) ($tier['retain_percent'] ?? 0),
        ], $tiers));

        if ($tiers !== []) {
            $tiers[array_key_last($tiers)]['more_than_days_before'] = null;
        }

        return $tiers;
    }

    /** @return list<string> */
    private function paymentMethods(User $guide): array
    {
        return array_values(array_filter([
            $guide->bar_allowed ? EffectiveBookingTerms::METHOD_CASH : null,
            $guide->banktransfer_allowed ? EffectiveBookingTerms::METHOD_BANK_TRANSFER : null,
            $guide->paypal_allowed ? EffectiveBookingTerms::METHOD_PAYPAL : null,
        ]));
    }
}
