<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Booking\BookingRescheduleSecurityTest as Base;

/** Booking\BookingRescheduleSecurityTest, rerun with the CRM on. */
class BookingRescheduleSecurityTest extends Base
{
    use RunsWithCrmOn;
}
