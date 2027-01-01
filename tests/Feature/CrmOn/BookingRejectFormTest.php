<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Booking\BookingRejectFormTest as Base;

/** Booking\BookingRejectFormTest, rerun with the CRM on. */
class BookingRejectFormTest extends Base
{
    use RunsWithCrmOn;
}
