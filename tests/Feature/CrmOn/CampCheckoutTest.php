<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Checkout\CampCheckoutTest as Base;

/** Checkout\CampCheckoutTest, rerun with the CRM on. */
class CampCheckoutTest extends Base
{
    use RunsWithCrmOn;
}
