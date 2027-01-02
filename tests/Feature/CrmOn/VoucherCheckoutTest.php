<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Checkout\VoucherCheckoutTest as Base;

/** Checkout\VoucherCheckoutTest, rerun with the CRM on. */
class VoucherCheckoutTest extends Base
{
    use RunsWithCrmOn;
}
