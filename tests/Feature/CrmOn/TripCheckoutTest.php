<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Checkout\TripCheckoutTest as Base;

/** Checkout\TripCheckoutTest, rerun with the CRM on. */
class TripCheckoutTest extends Base
{
    use RunsWithCrmOn;
}
