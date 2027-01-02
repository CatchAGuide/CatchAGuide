<?php

namespace App\Presenters\Guiding;

use App\Services\Guide\BookingTerms\EffectiveBookingTerms;

/**
 * Guest-facing payment and cancellation card on a tour page.
 * Reads the guide's effective booking terms (own terms, or the Catch A Guide standard).
 */
class TourPaymentTermsPresenter
{
    /**
     * @return array{
     *     steps: list<array{number: int, title: string, text: string}>,
     *     cancellation_rows: list<array{outcome: string, when: string}>,
     *     guide_cancels_note: string,
     *     methods: list<array{icon: string, label: string}>
     * }
     */
    public function present(EffectiveBookingTerms $terms): array
    {
        return [
            'steps' => $this->steps($terms),
            'cancellation_rows' => $this->cancellationRows($terms),
            'guide_cancels_note' => __('booking.payment_card.guide_cancels'),
            'methods' => $this->methods($terms),
        ];
    }

    /**
     * @return list<array{number: int, title: string, text: string}>
     */
    private function steps(EffectiveBookingTerms $terms): array
    {
        $steps = [[
            'title' => __('booking.payment_card.send_request'),
            'text' => __('booking.payment_card.send_request_text'),
        ]];

        if ($terms->depositPercent > 0) {
            $steps[] = [
                'title' => __('booking.payment_card.deposit', ['percent' => $terms->depositPercent]),
                'text' => trans_choice(
                    'booking.payment_card.deposit_due',
                    $terms->depositDueDaysAfterConfirmation,
                    ['count' => $terms->depositDueDaysAfterConfirmation],
                ),
            ];
        }

        $balance = 100 - $terms->depositPercent;
        if ($balance > 0) {
            $steps[] = [
                'title' => __('booking.payment_card.balance', ['percent' => $balance]),
                'text' => $this->balanceDue($terms->balanceDueDaysBeforeTour),
            ];
        }

        return array_map(function (array $step, int $index) {
            $step['number'] = $index + 1;

            return $step;
        }, $steps, array_keys($steps));
    }

    private function balanceDue(int $daysBeforeTour): string
    {
        if ($daysBeforeTour <= 0) {
            return __('booking.payment_card.balance_on_day');
        }

        return trans_choice('booking.payment_card.balance_before', $daysBeforeTour, ['count' => $daysBeforeTour]);
    }

    /**
     * @return list<array{outcome: string, when: string}>
     */
    private function cancellationRows(EffectiveBookingTerms $terms): array
    {
        $tiers = array_values($terms->cancellationTiers);
        $lastIndex = array_key_last($tiers);
        $previousDays = null;
        $rows = [];

        foreach ($tiers as $index => $tier) {
            $isLast = $index === $lastIndex;
            $days = $isLast ? $previousDays : $tier['more_than_days_before'];
            $rows[] = [
                'outcome' => $this->outcomeLabel((int) $tier['retain_percent']),
                'when' => $this->whenLabel($isLast, $days === null ? null : (int) $days),
            ];
            if (! $isLast && $tier['more_than_days_before'] !== null) {
                $previousDays = (int) $tier['more_than_days_before'];
            }
        }

        return $rows;
    }

    private function outcomeLabel(int $retainPercent): string
    {
        if ($retainPercent <= 0) {
            return __('booking.payment_card.full_refund');
        }

        if ($retainPercent >= 100) {
            return __('booking.payment_card.deposit_kept');
        }

        return __('booking.payment_card.percent_kept', ['percent' => $retainPercent]);
    }

    private function whenLabel(bool $isLast, ?int $days): string
    {
        if ($days === null || $days < 1) {
            return __('booking.payment_card.no_show');
        }

        $key = $isLast ? 'booking.payment_card.days_or_less' : 'booking.payment_card.more_than_days';

        return trans_choice($key, $days, ['count' => $days]);
    }

    /**
     * @return list<array{icon: string, label: string}>
     */
    private function methods(EffectiveBookingTerms $terms): array
    {
        $known = [
            EffectiveBookingTerms::METHOD_CASH => ['far fa-money-bill-alt', 'booking.payment_card.cash_on_site'],
            EffectiveBookingTerms::METHOD_BANK_TRANSFER => ['fas fa-university', 'booking.bank_transfer'],
            EffectiveBookingTerms::METHOD_PAYPAL => ['fab fa-paypal', 'booking.paypal'],
        ];

        $methods = [];
        foreach ($terms->paymentMethods as $method) {
            if (! isset($known[$method])) {
                continue;
            }
            [$icon, $label] = $known[$method];
            $methods[] = ['icon' => $icon, 'label' => __($label)];
        }

        return $methods;
    }
}
