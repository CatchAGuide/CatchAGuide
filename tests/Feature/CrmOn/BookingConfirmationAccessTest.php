<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Checkout\BookingConfirmationAccessTest as Base;

/** Checkout\BookingConfirmationAccessTest, rerun with the CRM on. */
class BookingConfirmationAccessTest extends Base
{
    use RunsWithCrmOn;
}
