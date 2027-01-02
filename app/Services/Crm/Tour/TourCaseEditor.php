<?php

namespace App\Services\Crm\Tour;

use App\Enums\Crm\ActivityType;
use App\Models\Booking;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\BookingService;
use App\Services\Crm\CaseSources;
use App\Services\Crm\CaseWorkflow;
use App\Services\HelperService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * "Edit" in a tour case: guests, price and date of the booking, inside the CRM (decided 27 Dec
 * 2026, instead of a link to the booking page). Guests and price change in place while the tour
 * lies ahead, with the commission recalculated; a new date is the admin reschedule (pending,
 * declined, expired or cancelled bookings only), which makes the request pending again and can
 * send the booking request emails again. Every change is logged in the case.
 */
class TourCaseEditor
{
    public function __construct(
        private CaseSources $sources,
        private CaseWorkflow $workflow,
        private HelperService $helper,
        private BookingService $bookings,
    ) {
    }

    public function booking(CrmCase $case): ?Booking
    {
        $record = $this->sources->recordOf($case);

        return $record instanceof Booking ? $record : null;
    }

    /**
     * @param  array{guests: int, price: float|string, date?: ?string, send_emails?: bool}  $data
     */
    public function update(CrmCase $case, array $data, Employee $by): Booking
    {
        $booking = $this->booking($case) ?? throw new InvalidArgumentException(__('crm.tour.errors.no_booking'));
        $changes = [];

        DB::transaction(function () use ($booking, $data, $by, &$changes) {
            $guests = max(1, (int) $data['guests']);
            $price = round((float) $data['price'], 2);

            if ($guests !== (int) $booking->count_of_users || $price !== round((float) $booking->price, 2)) {
                if ($booking->isBookingOver()) {
                    throw new InvalidArgumentException(__('crm.tour.errors.tour_over'));
                }
                $changes[] = __('crm.tour.edit.changed_guests_price', [
                    'guests_from' => (int) $booking->count_of_users,
                    'guests_to' => $guests,
                    'price_from' => number_format((float) $booking->price, 2, ',', '.'),
                    'price_to' => number_format($price, 2, ',', '.'),
                ]);
                $booking->forceFill([
                    'count_of_users' => $guests,
                    'price' => $price,
                    'cag_percent' => $this->helper->calculateRates($price),
                    'last_employee_id' => $by->id,
                ])->save();
            }

            $date = filled($data['date'] ?? null) ? Carbon::parse($data['date'])->toDateString() : null;
            $current = $booking->getBookingDate()?->toDateString();
            if ($date !== null && $date !== $current) {
                if (! in_array($booking->status, BookingService::adminReschedulableStatuses(), true)) {
                    throw new InvalidArgumentException(__('crm.tour.errors.not_reschedulable'));
                }
                $this->bookings->rescheduleGuidingBookingInPlace(
                    $booking,
                    $date,
                    sendEmails: (bool) ($data['send_emails'] ?? false),
                    employeeId: $by->id,
                    createdSource: 'admin',
                );
                $changes[] = __('crm.tour.edit.changed_date', ['from' => $current ?? '–', 'to' => $date]);
            }
        });

        if ($changes !== []) {
            $this->workflow->log($case, ActivityType::Note, $by, implode("\n", $changes));
        }

        return $booking->refresh();
    }
}
