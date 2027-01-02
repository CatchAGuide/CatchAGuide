<?php

namespace App\Services\Crm\Sources;

use App\Enums\Crm\ProductType;
use App\Enums\GuestBookingType;
use App\Models\SalesDocument;
use App\Models\TripBooking;
use Illuminate\Database\Eloquent\Builder;

/**
 * Trip requests (trip_bookings) → trip cases (Phase 5). Works exactly like camps.
 */
class TripRequestCaseSource extends VacationRequestCaseSource
{
    public const SOURCE_TYPE = 'trip_request';

    public function sourceType(): string
    {
        return self::SOURCE_TYPE;
    }

    public function modelClass(): string
    {
        return TripBooking::class;
    }

    public function importQuery(): Builder
    {
        return TripBooking::query()->with('trip');
    }

    public function offerSourceType(): string
    {
        return SalesDocument::SOURCE_TRIP_REQUEST;
    }

    protected function product(): ProductType
    {
        return ProductType::Trip;
    }

    protected function mailTargetPrefix(): string
    {
        return 'trip_booking_';
    }

    protected function guestType(): GuestBookingType
    {
        return GuestBookingType::Trip;
    }
}
