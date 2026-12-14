<?php

namespace App\Services\Finance;

use App\Models\Booking;
use App\Models\Camp;
use App\Models\CampVacationBooking;
use App\Models\Trip;
use App\Models\TripBooking;
use App\Models\Vacation;
use App\Models\VoucherOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FinanceAggregationService
{
    public function __construct(
        private readonly ProvisionCalculator $provisionCalculator,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getInvoiceRows(Request $request): array
    {
        $dateFilter = $this->getDateFilterMode($request);
        [$from, $to] = $this->getDateRange($request);

        $bookingRows = $this->getGuidingBookingRows($from, $to, $dateFilter);
        $tripRows = $this->getTripRequestRows($from, $to, $dateFilter);
        $campVacationRows = $this->getCampVacationRequestRows($from, $to, $dateFilter);
        $voucherRows = $this->getVoucherOrderRows($from, $to);

        $rows = array_merge($bookingRows, $tripRows, $campVacationRows, $voucherRows);

        usort($rows, function (array $a, array $b) {
            return ($b['booking_date_sort'] ?? 0) <=> ($a['booking_date_sort'] ?? 0);
        });

        return $rows;
    }

    /**
     * Returns [from,to] date range (inclusive) or [null,null].
     *
     * Supported query params:
     * - year=YYYY
     * - month=1..12 (requires year; if omitted we assume current year)
     * - quarter=1..4 (requires year; if omitted we assume current year)
     * - date_filter=reservation|booking (controls which date field is filtered; default reservation)
     *
     * @return array{0: Carbon|null, 1: Carbon|null}
     */
    private function getDateRange(Request $request): array
    {
        $year = trim((string) $request->query('year', ''));
        $month = trim((string) $request->query('month', ''));
        $quarter = trim((string) $request->query('quarter', ''));

        $yearInt = $year !== '' && ctype_digit($year) ? (int) $year : null;
        $monthInt = $month !== '' && ctype_digit($month) ? (int) $month : null;
        $quarterInt = $quarter !== '' && ctype_digit($quarter) ? (int) $quarter : null;

        if ($yearInt === null && $monthInt === null && $quarterInt === null) {
            return [null, null];
        }

        $yearInt = $yearInt ?? (int) now()->format('Y');

        if ($quarterInt !== null && $quarterInt >= 1 && $quarterInt <= 4) {
            $startMonth = match ($quarterInt) {
                1 => 1,
                2 => 4,
                3 => 7,
                default => 10,
            };
            $from = Carbon::create($yearInt, $startMonth, 1)->startOfDay();
            $to = $from->copy()->addMonths(2)->endOfMonth()->endOfDay();
            return [$from, $to];
        }

        if ($monthInt !== null && $monthInt >= 1 && $monthInt <= 12) {
            $from = Carbon::create($yearInt, $monthInt, 1)->startOfDay();
            $to = $from->copy()->endOfMonth()->endOfDay();
            return [$from, $to];
        }

        // Year-only filter
        $from = Carbon::create($yearInt, 1, 1)->startOfDay();
        $to = Carbon::create($yearInt, 12, 31)->endOfDay();
        return [$from, $to];
    }

    /**
     * @return 'reservation'|'booking'
     */
    private function getDateFilterMode(Request $request): string
    {
        $mode = strtolower(trim((string) $request->query('date_filter', 'reservation')));
        return in_array($mode, ['reservation', 'booking'], true) ? $mode : 'reservation';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getGuidingBookingRows(?Carbon $from, ?Carbon $to, string $dateFilter): array
    {
        $bookingsQuery = Booking::query()
            ->with(['guiding.user', 'registeredUser', 'guestUser', 'financeItem', 'calendar_schedule', 'blocked_event'])
            ->where('status', 'accepted')
            ->latest();

        if ($from && $to) {
            if ($dateFilter === 'booking') {
                $bookingsQuery->whereBetween('created_at', [$from, $to]);
            } else {
                $bookingsQuery->whereReservationDateBetween($from, $to);
            }
        }

        $bookings = $bookingsQuery->get();

        return $bookings->map(function (Booking $booking) {
            $finance = $booking->financeItem;

            $guestName = null;
            $guestEmail = null;
            $guestPhone = trim(($booking->phone_country_code ?? '') . ' ' . ($booking->phone ?? ''));

            if ($booking->user) {
                $guestName = trim(($booking->user->firstname ?? '') . ' ' . ($booking->user->lastname ?? '')) ?: null;
                $guestEmail = $booking->email ?? ($booking->user->email ?? null);
                if (!$guestPhone && method_exists($booking, 'getFullPhoneNumber')) {
                    $guestPhone = $booking->getFullPhoneNumber();
                }
            } else {
                $guestName = 'Guest';
                $guestEmail = $booking->email ?? null;
            }

            $guideName = $booking->guiding && $booking->guiding->user
                ? (string) ($booking->guiding->user->full_name ?? trim(($booking->guiding->user->firstname ?? '') . ' ' . ($booking->guiding->user->lastname ?? '')))
                : null;
            $guideEmail = $booking->guiding && $booking->guiding->user ? ($booking->guiding->user->email ?? null) : null;

            $price = $booking->price !== null ? (float) $booking->price : null;
            $extras = $booking->total_extra_price !== null ? (float) $booking->total_extra_price : 0.0;
            // `price` already includes extras; extras is kept for breakdown only.
            $gross = $price !== null ? $booking->getGrossAmount() : null;

            $provision = $this->provisionCalculator->getProvisionAmount($gross, $booking->created_at);
            $tax = $this->provisionCalculator->getTaxAmount($provision);

            $reservationDate = $booking->getBookingDate();
            $invoiceSentAt = $finance?->invoice_sent_at;
            $invoiceDueAt = $finance?->invoice_due_at;
            $paidAt = $finance?->paid_at;
            $paidStatus = $finance?->paid_status ?? 'unpaid';
            $overdueDays = 0;
            if ($paidStatus !== 'paid' && $invoiceDueAt && $invoiceDueAt->isPast()) {
                $overdueDays = $invoiceDueAt->diffInDays(now());
            }

            return [
                'source_key' => 'booking',
                'id' => $booking->id,
                'booking_no' => 'B-' . $booking->id,
                'source' => 'Guiding' . ($booking->created_source ? (' (' . $booking->created_source . ')') : ''),
                'booking_date' => optional($booking->created_at)->format('Y-m-d H:i') ?? '—',
                'booking_date_iso' => optional($booking->created_at)->format('Y-m-d') ?? null,
                'booking_date_sort' => optional($booking->created_at)->timestamp ?? 0,
                'guest_name' => $guestName ?: '—',
                'guest_email' => $guestEmail ?: '—',
                'guest_phone' => $guestPhone ?: '—',
                'guide_name' => $guideName ?: '—',
                'guide_email' => $guideEmail ?: '—',
                'price' => $gross,
                'provision' => $provision,
                'tax' => $tax,
                'acceptance_status' => $booking->status ?? '—',
                'invoice_sent' => (bool) ($finance && $finance->invoice_status === 'sent'),
                'invoice_sent_at' => $invoiceSentAt,
                'invoice_sent_at_iso' => $invoiceSentAt ? $invoiceSentAt->toDateTimeString() : null,
                'invoice_due_at' => $invoiceDueAt,
                'invoice_due_at_iso' => $invoiceDueAt ? $invoiceDueAt->toDateTimeString() : null,
                'paid_status' => $paidStatus,
                'paid_at' => $paidAt,
                'paid_at_iso' => $paidAt ? $paidAt->toDateTimeString() : null,
                'overdue_days' => $overdueDays,
                'reservation_date' => $reservationDate ? $reservationDate->format('Y-m-d') : '—',
                'reservation_date_iso' => $reservationDate ? $reservationDate->format('Y-m-d') : null,
            ];
        })->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getTripRequestRows(?Carbon $from, ?Carbon $to, string $dateFilter): array
    {
        $requestsQuery = TripBooking::query()
            ->with(['financeItem'])
            ->where('status', TripBooking::STATUS_DONE)
            ->excludingNoReply()
            ->latest();

        if ($from && $to) {
            if ($dateFilter === 'booking') {
                $requestsQuery->whereBetween('created_at', [$from, $to]);
            } else {
                $requestsQuery->whereBetween('preferred_date', [$from->toDateString(), $to->toDateString()]);
            }
        }

        $requests = $requestsQuery->get();

        $tripIds = $requests->pluck('source_id')->filter()->unique()->values();
        $tripsById = Trip::query()
            ->whereIn('id', $tripIds)
            ->get()
            ->keyBy('id');

        return $requests->map(function (TripBooking $req) use ($tripsById) {
            $finance = $req->financeItem;

            $trip = $tripsById->get($req->source_id);
            $price = null;
            if ($trip) {
                $lowest = method_exists($trip, 'getLowestPrice') ? (float) $trip->getLowestPrice() : null;
                $price = ($lowest !== null && $lowest > 0) ? $lowest : null;
            }

            $provision = $this->provisionCalculator->getProvisionAmount($price, $req->created_at);
            $tax = $this->provisionCalculator->getTaxAmount($provision);

            $invoiceSentAt = $finance?->invoice_sent_at;
            $invoiceDueAt = $finance?->invoice_due_at;
            $paidAt = $finance?->paid_at;
            $paidStatus = $finance?->paid_status ?? 'unpaid';
            $overdueDays = 0;
            if ($paidStatus !== 'paid' && $invoiceDueAt && $invoiceDueAt->isPast()) {
                $overdueDays = $invoiceDueAt->diffInDays(now());
            }

            $guestPhone = trim(($req->phone_country_code ?? '') . ' ' . ($req->phone ?? ''));

            return [
                'source_key' => 'trip',
                'id' => $req->id,
                'booking_no' => 'T-' . $req->id,
                'source' => 'Trip',
                'booking_date' => optional($req->created_at)->format('Y-m-d H:i') ?? '—',
                'booking_date_iso' => optional($req->created_at)->format('Y-m-d') ?? null,
                'booking_date_sort' => optional($req->created_at)->timestamp ?? 0,
                'guest_name' => $req->name ?: '—',
                'guest_email' => $req->email ?: '—',
                'guest_phone' => $guestPhone ?: '—',
                'guide_name' => '—',
                'guide_email' => '—',
                'price' => $price,
                'provision' => $provision,
                'tax' => $tax,
                'acceptance_status' => $req->status ?? '—',
                'invoice_sent' => (bool) ($finance && $finance->invoice_status === 'sent'),
                'invoice_sent_at' => $invoiceSentAt,
                'invoice_sent_at_iso' => $invoiceSentAt ? $invoiceSentAt->toDateTimeString() : null,
                'invoice_due_at' => $invoiceDueAt,
                'invoice_due_at_iso' => $invoiceDueAt ? $invoiceDueAt->toDateTimeString() : null,
                'paid_status' => $paidStatus,
                'paid_at' => $paidAt,
                'paid_at_iso' => $paidAt ? $paidAt->toDateTimeString() : null,
                'overdue_days' => $overdueDays,
                'reservation_date' => optional($req->preferred_date)->format('Y-m-d') ?: '—',
                'reservation_date_iso' => optional($req->preferred_date)->format('Y-m-d') ?: null,
            ];
        })->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getCampVacationRequestRows(?Carbon $from, ?Carbon $to, string $dateFilter): array
    {
        $requestsQuery = CampVacationBooking::query()
            ->with(['financeItem'])
            ->where('status', CampVacationBooking::STATUS_DONE)
            ->excludingNoReply()
            ->latest();

        if ($from && $to) {
            if ($dateFilter === 'booking') {
                $requestsQuery->whereBetween('created_at', [$from, $to]);
            } else {
                $requestsQuery->whereBetween('preferred_date', [$from->toDateString(), $to->toDateString()]);
            }
        }

        $requests = $requestsQuery->get();

        $campIds = $requests->where('source_type', CampVacationBooking::SOURCE_CAMP)->pluck('source_id')->filter()->unique()->values();
        $vacationIds = $requests->where('source_type', CampVacationBooking::SOURCE_VACATION)->pluck('source_id')->filter()->unique()->values();

        $campsById = Camp::query()->whereIn('id', $campIds)->get()->keyBy('id');
        $vacationsById = Vacation::query()->whereIn('id', $vacationIds)->get()->keyBy('id');

        return $requests->map(function (CampVacationBooking $req) use ($campsById, $vacationsById) {
            $finance = $req->financeItem;

            $price = null;
            $sourceType = strtolower((string) $req->source_type);
            if ($sourceType === CampVacationBooking::SOURCE_CAMP) {
                $camp = $campsById->get($req->source_id);
                if ($camp) {
                    $low = method_exists($camp, 'getLowestPrice') ? (float) $camp->getLowestPrice() : null;
                    $price = ($low !== null && $low > 0) ? $low : null;
                }
            } elseif ($sourceType === CampVacationBooking::SOURCE_VACATION) {
                $vac = $vacationsById->get($req->source_id);
                if ($vac) {
                    $p = $vac->package_price_per_person ?? $vac->accommodation_price ?? null;
                    $p = $p !== null ? (float) $p : null;
                    $price = ($p !== null && $p > 0) ? $p : null;
                }
            }

            $provision = $this->provisionCalculator->getProvisionAmount($price, $req->created_at);
            $tax = $this->provisionCalculator->getTaxAmount($provision);

            $invoiceSentAt = $finance?->invoice_sent_at;
            $invoiceDueAt = $finance?->invoice_due_at;
            $paidAt = $finance?->paid_at;
            $paidStatus = $finance?->paid_status ?? 'unpaid';
            $overdueDays = 0;
            if ($paidStatus !== 'paid' && $invoiceDueAt && $invoiceDueAt->isPast()) {
                $overdueDays = $invoiceDueAt->diffInDays(now());
            }

            $guestPhone = trim(($req->phone_country_code ?? '') . ' ' . ($req->phone ?? ''));
            $sourceLabel = ucfirst($sourceType ?: 'Camp/Vacation');

            return [
                'source_key' => 'camp_vacation',
                'id' => $req->id,
                'booking_no' => 'CV-' . $req->id,
                'source' => $sourceLabel,
                'booking_date' => optional($req->created_at)->format('Y-m-d H:i') ?? '—',
                'booking_date_iso' => optional($req->created_at)->format('Y-m-d') ?? null,
                'booking_date_sort' => optional($req->created_at)->timestamp ?? 0,
                'guest_name' => $req->name ?: '—',
                'guest_email' => $req->email ?: '—',
                'guest_phone' => $guestPhone ?: '—',
                'guide_name' => '—',
                'guide_email' => '—',
                'price' => $price,
                'provision' => $provision,
                'tax' => $tax,
                'acceptance_status' => $req->status ?? '—',
                'invoice_sent' => (bool) ($finance && $finance->invoice_status === 'sent'),
                'invoice_sent_at' => $invoiceSentAt,
                'invoice_sent_at_iso' => $invoiceSentAt ? $invoiceSentAt->toDateTimeString() : null,
                'invoice_due_at' => $invoiceDueAt,
                'invoice_due_at_iso' => $invoiceDueAt ? $invoiceDueAt->toDateTimeString() : null,
                'paid_status' => $paidStatus,
                'paid_at' => $paidAt,
                'paid_at_iso' => $paidAt ? $paidAt->toDateTimeString() : null,
                'overdue_days' => $overdueDays,
                'reservation_date' => optional($req->preferred_date)->format('Y-m-d') ?: '—',
                'reservation_date_iso' => optional($req->preferred_date)->format('Y-m-d') ?: null,
            ];
        })->values()->all();
    }

    /**
     * Gift voucher orders. The purchase itself triggers the commission, so every order is
     * billable and both date filters use the purchase date (a voucher has no tour date).
     * Provision is the commission snapshotted on the order.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getVoucherOrderRows(?Carbon $from, ?Carbon $to): array
    {
        // Landing page requests carry no tour and no commission until CaG issues them.
        $ordersQuery = VoucherOrder::query()
            ->orders()
            ->with(['financeItem', 'guide'])
            ->latest();

        if ($from && $to) {
            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        return $ordersQuery->get()->map(function (VoucherOrder $order) {
            $finance = $order->financeItem;
            $provision = (float) $order->commission_amount;
            $tax = $this->provisionCalculator->getTaxAmount($provision);

            $invoiceSentAt = $finance?->invoice_sent_at;
            $invoiceDueAt = $finance?->invoice_due_at;
            $paidAt = $finance?->paid_at;
            $paidStatus = $finance?->paid_status ?? 'unpaid';
            $overdueDays = 0;
            if ($paidStatus !== 'paid' && $invoiceDueAt && $invoiceDueAt->isPast()) {
                $overdueDays = $invoiceDueAt->diffInDays(now());
            }

            $purchaseDate = optional($order->created_at)->format('Y-m-d');

            return [
                'source_key' => 'voucher',
                'id' => $order->id,
                'booking_no' => $order->voucher_code,
                'source' => 'Gift voucher '.$order->voucher_code,
                'booking_date' => optional($order->created_at)->format('Y-m-d H:i') ?? '—',
                'booking_date_iso' => $purchaseDate,
                'booking_date_sort' => optional($order->created_at)->timestamp ?? 0,
                'guest_name' => $order->buyerName() ?: '—',
                'guest_email' => $order->buyer_email ?: '—',
                'guest_phone' => $order->buyerPhone() ?: '—',
                'guide_name' => $order->guide ? (trim($order->guide->firstname.' '.$order->guide->lastname) ?: '—') : '—',
                'guide_email' => $order->guide?->email ?: '—',
                'price' => (float) $order->price_total,
                'provision' => $provision,
                'tax' => $tax,
                'acceptance_status' => 'ordered',
                'invoice_sent' => (bool) ($finance && $finance->invoice_status === 'sent'),
                'invoice_sent_at' => $invoiceSentAt,
                'invoice_sent_at_iso' => $invoiceSentAt ? $invoiceSentAt->toDateTimeString() : null,
                'invoice_due_at' => $invoiceDueAt,
                'invoice_due_at_iso' => $invoiceDueAt ? $invoiceDueAt->toDateTimeString() : null,
                'paid_status' => $paidStatus,
                'paid_at' => $paidAt,
                'paid_at_iso' => $paidAt ? $paidAt->toDateTimeString() : null,
                'overdue_days' => $overdueDays,
                'reservation_date' => $purchaseDate ?? '—',
                'reservation_date_iso' => $purchaseDate,
            ];
        })->values()->all();
    }
}

