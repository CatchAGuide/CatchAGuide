<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Booking\BookingAcceptSecurityTest as Base;

/** Booking\BookingAcceptSecurityTest, rerun with the CRM on. */
class BookingAcceptSecurityTest extends Base
{
    use RunsWithCrmOn;
}
