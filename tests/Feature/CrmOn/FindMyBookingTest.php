<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\GuestBooking\FindMyBookingTest as Base;

/** GuestBooking\FindMyBookingTest, rerun with the CRM on. */
class FindMyBookingTest extends Base
{
    use RunsWithCrmOn;
}
