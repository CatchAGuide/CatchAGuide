<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Checkout\TourCheckoutTest as Base;

/** Checkout\TourCheckoutTest, rerun with the CRM on. */
class TourCheckoutTest extends Base
{
    use RunsWithCrmOn;
}
