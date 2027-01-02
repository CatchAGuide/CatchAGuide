<?php

namespace App\Services\Crm\Sources;

use App\Enums\Crm\ProductType;
use App\Enums\GuestBookingType;
use App\Models\CampVacationBooking;
use App\Models\SalesDocument;
use Illuminate\Database\Eloquent\Builder;

/**
 * Camp requests (camp_vacation_bookings) → camp cases (Phase 4).
 */
class CampRequestCaseSource extends VacationRequestCaseSource
{
    public const SOURCE_TYPE = 'camp_request';

    public function sourceType(): string
    {
        return self::SOURCE_TYPE;
    }

    public function modelClass(): string
    {
        return CampVacationBooking::class;
    }

    public function importQuery(): Builder
    {
        return CampVacationBooking::query();
    }

    public function offerSourceType(): string
    {
        return SalesDocument::SOURCE_CAMP_REQUEST;
    }

    protected function product(): ProductType
    {
        return ProductType::Camp;
    }

    protected function mailTargetPrefix(): string
    {
        return 'camp_vacation_booking_';
    }

    protected function guestType(): GuestBookingType
    {
        return GuestBookingType::Camp;
    }
}
