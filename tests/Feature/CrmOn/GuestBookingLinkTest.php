<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\GuestBooking\GuestBookingLinkTest as Base;

/** GuestBooking\GuestBookingLinkTest, rerun with the CRM on. */
class GuestBookingLinkTest extends Base
{
    use RunsWithCrmOn;
}
