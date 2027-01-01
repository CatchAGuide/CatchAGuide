<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Admin\GuidingBookingStatusHistoryTest as Base;

/** Admin\GuidingBookingStatusHistoryTest, rerun with the CRM on. */
class GuidingBookingStatusHistoryTest extends Base
{
    use RunsWithCrmOn;
}
