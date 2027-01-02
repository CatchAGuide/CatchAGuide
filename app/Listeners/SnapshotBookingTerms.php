<?php

namespace App\Listeners;

use App\Events\BookingStatusChanged;
use App\Services\Guide\BookingTerms\BookingTermsResolver;

/**
 * Stores the guide's effective booking terms on a tour booking when the guide confirms it
 * (Trello #1024, spec 6): later changes on the Booking terms page don't change the terms of
 * bookings already confirmed. Runs synchronously on purpose, so the snapshot is the terms at
 * the moment of confirmation. Payment details (IBAN, PayPal) are not copied, only which
 * methods were accepted.
 */
class SnapshotBookingTerms
{
    public function __construct(private readonly BookingTermsResolver $resolver) {}

    public function handle(BookingStatusChanged $event): void
    {
        $booking = $event->booking;
        if ($event->status !== 'accepted' || filled($booking->booking_terms)) {
            return;
        }

        $guide = $booking->guiding?->user;
        if (! $guide) {
            return;
        }

        $booking->booking_terms = $this->resolver->effective($guide)->toArray()
            + ['confirmed_at' => now()->toIso8601String()];
        $booking->saveQuietly();
    }
}
