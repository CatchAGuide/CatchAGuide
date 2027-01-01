<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Customer\CustomerAreaTest as Base;

/** Customer\CustomerAreaTest, rerun with the CRM on. */
class CustomerAreaTest extends Base
{
    use RunsWithCrmOn;
}
