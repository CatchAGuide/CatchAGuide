<?php

namespace App\Presenters\Vacation;

use Illuminate\Support\Carbon;

/**
 * Human-readable camp checkout estimate: price lines, totals and the plain-text summary that
 * goes into the request's message (admin list + notification mails). The checkout page renders
 * the same lines client-side from resources/js/checkout/camp-pricing.js.
 */
class CampQuotePresenter
{
    /**
     * @param  array{type: string, name: string, quantity: int, unit_price: ?float, amount: float}  $line
     */
    public function lineLabel(array $line): string
    {
        $quantity = (int) $line['quantity'];

        $label = match ($line['type']) {
            'accommodation' => __('checkout.camp.line_accommodation', [
                'name' => $line['name'],
                'nights' => trans_choice('checkout.camp.nights_count', $quantity, ['count' => $quantity]),
            ]),
            'boat' => __('checkout.camp.line_boat', [
                'days' => trans_choice('checkout.camp.days_count', $quantity, ['count' => $quantity]),
            ]),
            'tour' => __('checkout.camp.line_tour', ['name' => $line['name']]),
            default => $line['name'],
        };

        $unitPrice = $line['unit_price'] ?? null;
        $exact = $unitPrice !== null
            && $quantity > 0
            && abs($unitPrice * $quantity - (float) $line['amount']) < 0.01;

        // Accommodation/boat already include the quantity word in the label.
        if ($exact && in_array($line['type'], ['accommodation', 'boat'], true)) {
            return __('checkout.camp.line_rate', ['label' => $label, 'price' => $this->money($unitPrice)]);
        }

        // Tours and specials: "name · 3 guests × 150 €" or "name · 2 days × 450 €"
        if ($exact && in_array($line['type'], ['tour', 'special'], true)) {
            $countKey = ($line['basis'] ?? 'persons') === 'days'
                ? 'checkout.camp.days_count'
                : 'checkout.camp.persons_count';

            return $label.' · '.__('checkout.camp.line_calc', [
                'count' => trans_choice($countKey, $quantity, ['count' => $quantity]),
                'price' => $this->money($unitPrice),
            ]);
        }

        return $label;
    }

    /**
     * @param  list<array{type: string, name: string, quantity: int, unit_price: ?float, amount: float}>  $lines
     * @return list<array{label: string, amount: string}>
     */
    public function lines(array $lines): array
    {
        return array_map(fn (array $line) => [
            'label' => $this->lineLabel($line),
            'amount' => (float) $line['amount'] > 0 ? $this->money((float) $line['amount']) : __('checkout.camp.on_request'),
        ], $lines);
    }

    public function total(?float $total): string
    {
        return $total !== null && $total > 0
            ? __('checkout.camp.approx', ['amount' => $this->money($total)])
            : __('checkout.camp.on_request');
    }

    public function stay(int $nights, int $persons): string
    {
        return trans_choice('checkout.camp.nights_count', $nights, ['count' => $nights])
            .' · '.trans_choice('checkout.camp.persons_count', $persons, ['count' => $persons]);
    }

    public function date(Carbon|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return Carbon::parse($date)->format(app()->getLocale() === 'de' ? 'd.m.Y' : 'M j, Y');
    }

    /**
     * Plain-text request summary stored as the request's message.
     *
     * @param  list<array{type: string, name: string, quantity: int, unit_price: ?float, amount: float}>  $lines
     */
    /**
     * @param  list<int>  $tourDays
     * @param  list<int>  $boatDays
     */
    public function summary(
        ?string $arrival,
        int $nights,
        int $persons,
        array $lines,
        float $total,
        string $guestMessage,
        array $tourDays = [],
        array $boatDays = [],
    ): string {
        $rows = [__('checkout.camp.summary.heading')];

        if ($formattedArrival = $this->date($arrival)) {
            $rows[] = __('checkout.camp.summary.arrival').': '.$formattedArrival;
        }

        $rows[] = __('checkout.camp.summary.stay').': '.$this->stay($nights, $persons);

        if ($tourDays !== []) {
            $labels = array_map(fn (int $day) => $this->stayDayLabel($day, $arrival), $tourDays);
            $rows[] = __('checkout.camp.summary.tour_day').': '.implode(', ', $labels);
        }

        if ($boatDays !== []) {
            $labels = array_map(fn (int $day) => $this->stayDayLabel($day, $arrival), $boatDays);
            $rows[] = __('checkout.camp.summary.boat_day').': '.implode(', ', $labels);
        }

        foreach ($this->lines($lines) as $line) {
            $rows[] = '- '.$line['label'].': '.$line['amount'];
        }

        $rows[] = __('checkout.camp.summary.total').': '.$this->total($total);

        if (trim($guestMessage) !== '') {
            $rows[] = '';
            $rows[] = __('checkout.camp.summary.guest_message').':';
            $rows[] = trim($guestMessage);
        }

        return implode("\n", $rows);
    }

    public function stayDayLabel(int $day, ?string $arrival = null): string
    {
        if ($arrival !== null && $arrival !== '') {
            $date = Carbon::parse($arrival)->addDays($day - 1);

            return __('checkout.camp.tour_day_option_dated', [
                'day' => $day,
                'date' => $this->date($date),
            ]);
        }

        return __('checkout.camp.tour_day_option', ['day' => $day]);
    }

    /** @deprecated Use stayDayLabel() */
    public function tourDayLabel(int $tourDay, ?string $arrival = null): string
    {
        return $this->stayDayLabel($tourDay, $arrival);
    }

    /**
     * Whole euros without decimals, cents only when present: "1.234 €" (de) / "€1,234" (en).
     */
    public function money(float $amount): string
    {
        $decimals = abs($amount - round($amount)) < 0.005 ? 0 : 2;

        return app()->getLocale() === 'de'
            ? number_format($amount, $decimals, ',', '.')."\u{00A0}€"
            : '€'.number_format($amount, $decimals, '.', ',');
    }
}
