<?php

namespace App\Listeners\Crm;

use App\Enums\Sales\SalesEventType;
use App\Models\BookingStatusChange;
use App\Models\CampVacationBooking;
use App\Models\SalesDocumentEvent;
use App\Models\TripBooking;
use App\Services\Booking\BookingStatusHistory;
use Throwable;

/**
 * An offer of a camp or trip request moves the request (and through CaseSync its case): sending
 * the offer → Offer sent; sending the booking confirmation → Booked (D35). Viewed, accepted,
 * declined and expired change nothing by themselves (D34); the case rules turn them into tasks.
 */
class SyncOfferToCase
{
    public function __construct(private BookingStatusHistory $history)
    {
    }

    public function __invoke(SalesDocumentEvent $event): void
    {
        if (! config('crm.enabled')) {
            return;
        }

        try {
            $request = $event->document?->sourceRequest();
            if (! $request instanceof CampVacationBooking && ! $request instanceof TripBooking) {
                return;
            }

            match ($event->type) {
                SalesEventType::OfferSent => $this->offerSent($request, $event),
                SalesEventType::ConfirmationSent => $this->history->change(
                    $request,
                    $request::STATUS_BOOKED,
                    $event->employee,
                    BookingStatusChange::REASON_CONFIRMATION_SENT,
                ),
                default => null,
            };
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Only from the steps before it: a new version for a booked guest doesn't move the request back.
     */
    private function offerSent(CampVacationBooking|TripBooking $request, SalesDocumentEvent $event): void
    {
        if (! in_array($request->status, [$request::STATUS_NEW, $request::STATUS_CLARIFYING], true)) {
            return;
        }

        $this->history->change($request, $request::STATUS_OFFER_SENT, $event->employee, BookingStatusChange::REASON_OFFER_SENT);
    }
}
