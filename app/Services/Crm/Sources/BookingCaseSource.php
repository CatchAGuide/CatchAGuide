<?php

namespace App\Services\Crm\Sources;

use App\Contracts\Crm\CaseSourceAdapter;
use App\Enums\BookingStatus;
use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Events\BookingStatusChanged;
use App\Exceptions\Crm\CaseStatusNotWritable;
use App\Services\Guide\Area\GuideBookingActionException;
use App\Models\Booking;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Booking\QueuedBookingJobPurger;
use App\Services\Guide\Area\GuideBookingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tour bookings (bookings) → tour cases, process "system booking" (Phase 3). Mapping (plan v2):
 * pending = Requested, accepted with the tour ahead = Booked, accepted with the tour passed =
 * Completed (Closed once set by hand), declined / expired / cancelled = Lost. Completed and Closed
 * exist only in the CRM (OP4).
 *
 * Writing back (D30, OP1–OP4): Booked accepts the request for the guide through the guide's own
 * accept action (normal emails); Lost on an accepted tour is a cancellation by the guest (only the
 * guide is emailed, OP2); Lost on a pending request must go through the guide's decline form
 * (D21); Closed marks the booking paid (OP4). Reopening writes nothing (D32): a declined booking
 * is pending again only after it is rescheduled.
 */
class BookingCaseSource implements CaseSourceAdapter
{
    public const SOURCE_TYPE = 'booking';

    /** Stored values of a booking that ended without a tour. */
    public const ENDED = ['rejected', 'expired', 'cancelled', 'storniert'];

    public function __construct(
        private GuideBookingService $guideBookings,
        private QueuedBookingJobPurger $queuedJobPurger,
    ) {
    }

    public function sourceType(): string
    {
        return self::SOURCE_TYPE;
    }

    public function modelClass(): string
    {
        return Booking::class;
    }

    public function syncs(Model $record): bool
    {
        return filled($record->status);
    }

    /**
     * @param  Booking  $record
     */
    public function caseAttributes(Model $record): array
    {
        $customer = $record->user;
        $date = $record->getBookingDate();
        $name = trim(($customer?->firstname ?? '').' '.($customer?->lastname ?? ''));

        return [
            'product_type' => ProductType::Tour,
            'process_type' => ProcessType::System,
            'channel' => $record->created_by_id ? CaseChannel::Other : CaseChannel::Website,
            'customer_name' => $name !== '' ? $name : null,
            'customer_email' => $record->customerEmail(),
            'customer_phone' => $record->getFullPhoneNumber() ?: ($customer?->phone ?? null),
            'language' => $this->language($record),
            'listing_type' => 'tour',
            'listing_id' => $record->guiding_id,
            'travel_from' => $date?->toDateString(),
            'travel_to' => $date?->toDateString(),
            'guests' => $record->count_of_users ? (int) $record->count_of_users : null,
            'case_number' => $record->booking_number,
            'lost_reason' => $this->endedLabel($record),
        ];
    }

    /**
     * @param  Booking  $record
     */
    public function statusFor(Model $record, ?CrmCase $case): CaseStatus
    {
        $status = strtolower((string) $record->status);

        if ($status === 'pending') {
            return CaseStatus::OfferSent;
        }
        if (in_array($status, self::ENDED, true)) {
            return CaseStatus::Lost;
        }

        // accepted
        if ($case?->status === CaseStatus::Closed) {
            return CaseStatus::Closed;
        }
        $date = $record->getBookingDate();

        return $date !== null && $date->copy()->startOfDay()->lt(Carbon::today())
            ? CaseStatus::Completed
            : CaseStatus::Booked;
    }

    /**
     * @param  Booking  $record
     */
    public function writeStatus(Model $record, CaseStatus $status, ?Employee $by, ?string $reason): void
    {
        $current = strtolower((string) $record->status);

        match ($status) {
            CaseStatus::Booked => $this->accept($record, $current),
            CaseStatus::Lost => $this->end($record, $current, $reason),
            CaseStatus::Completed => $this->requireAccepted($current),
            CaseStatus::Closed => $this->close($record, $current),
            // Requested again (reopening, D32), New, Clarifying: nothing in the booking changes.
            default => null,
        };
    }

    /**
     * @param  Booking  $record
     */
    public function afterCaseCreated(Model $record, CrmCase $case): void
    {
        if (blank($record->booking_number)) {
            $record->forceFill(['booking_number' => $case->case_number])->saveQuietly();
        }
    }

    public function importQuery(): Builder
    {
        return Booking::query()->whereNotNull('status')->where('status', '!=', '')->with(['registeredUser', 'guestUser', 'calendar_schedule', 'blocked_event']);
    }

    /**
     * @param  Booking  $record
     */
    public function emailTargets(Model $record): array
    {
        return ['booking_'.$record->getKey(), 'admin_booking_'.$record->getKey(), 'tour_'.$record->getKey()];
    }

    private function accept(Booking $booking, string $current): void
    {
        if ($current === 'accepted') {
            return;
        }
        if ($current !== 'pending') {
            throw CaseStatusNotWritable::because('crm.tour.errors.reschedule_first');
        }

        try {
            $this->guideBookings->accept($booking);
        } catch (GuideBookingActionException $e) {
            // The guide's own message: already answered, expired, or the day is taken.
            throw new CaseStatusNotWritable($e->getMessage(), previous: $e);
        }
    }

    /**
     * Lost: a pending request is declined with the guide's form (D21); an accepted tour is
     * cancelled by the guest (OP1, OP2). Already ended: nothing to write.
     */
    private function end(Booking $booking, string $current, ?string $reason): void
    {
        if (in_array($current, self::ENDED, true)) {
            return;
        }
        if ($current === 'pending') {
            throw CaseStatusNotWritable::because('crm.tour.errors.decline_with_form');
        }

        $cancelled = DB::transaction(function () use ($booking, $reason) {
            $locked = Booking::whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'accepted') {
                throw CaseStatusNotWritable::because('crm.tour.errors.not_accepted');
            }

            $locked->forceFill([
                'status' => BookingStatus::Cancelled->value,
                'cancel_reason' => 'other',
                'cancelled_by' => 'guest',
                'cancelled_at' => now(),
                'additional_information' => $reason ?: $locked->additional_information,
            ])->save();

            return $locked;
        });

        // Guest cancellation: BookingAcceptedListener emails the guide (and the office), not the guest.
        event(new BookingStatusChanged($cancelled, 'cancelled'));
        $this->queuedJobPurger->purge($cancelled);
    }

    private function close(Booking $booking, string $current): void
    {
        $this->requireAccepted($current);
        if (! $booking->is_paid) {
            $booking->forceFill(['is_paid' => true])->save();
        }
    }

    private function requireAccepted(string $current): void
    {
        if ($current !== 'accepted') {
            throw CaseStatusNotWritable::because('crm.tour.errors.not_accepted');
        }
    }

    private function language(Booking $booking): ?string
    {
        $language = $booking->language ?: ($booking->user?->language ?? null);

        return in_array($language, ['de', 'en'], true) ? $language : null;
    }

    /**
     * What the booking table says for a Lost case (plan v2: the log names declined, expired or
     * cancelled). Old rows: the expiry job stored cancelled with the expired reason.
     */
    private function endedLabel(Booking $booking): ?string
    {
        $status = strtolower((string) $booking->status);
        if (! in_array($status, self::ENDED, true)) {
            return null;
        }
        if ($status === 'rejected') {
            return __('crm.tour.ended.declined');
        }
        if ($status === 'expired' || ($status !== 'storniert' && ! $booking->cancelled_by
            && $booking->statusChanges()->where('reason', BookingStatus::expiryReason())->exists())) {
            return __('crm.tour.ended.expired');
        }

        return $booking->cancelled_by
            ? __('crm.tour.ended.cancelled_by', ['by' => __('crm.tour.by.'.($booking->cancelled_by === 'guide' ? 'guide' : 'guest'))])
            : __('crm.tour.ended.cancelled');
    }
}
