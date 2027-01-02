<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Admin\RequestStatusHistoryAdminTest as Base;

/** Admin\RequestStatusHistoryAdminTest, rerun with the CRM on. */
class RequestStatusHistoryAdminTest extends Base
{
    use RunsWithCrmOn;
}
