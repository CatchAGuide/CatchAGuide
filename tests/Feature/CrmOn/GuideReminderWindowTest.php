<?php

namespace Tests\Feature\CrmOn;

use Tests\Feature\Booking\GuideReminderWindowTest as Base;

/** Booking\GuideReminderWindowTest, rerun with the CRM on. */
class GuideReminderWindowTest extends Base
{
    use RunsWithCrmOn;
}
