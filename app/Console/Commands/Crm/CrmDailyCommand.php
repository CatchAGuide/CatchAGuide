<?php

namespace App\Console\Commands\Crm;

use App\Services\Crm\CompleteTravelledCases;
use Illuminate\Console\Command;

/**
 * Daily CRM check: Booked tours, camps and trips whose travel date has passed become Completed.
 * Does nothing while CRM_ENABLED is off.
 */
class CrmDailyCommand extends Command
{
    protected $signature = 'crm:daily';

    protected $description = 'Move travelled CRM cases to Completed';

    public function handle(CompleteTravelledCases $completer): int
    {
        if (! config('crm.enabled')) {
            $this->info('CRM is off (CRM_ENABLED).');

            return self::SUCCESS;
        }

        $this->info($completer->run().' cases completed.');

        return self::SUCCESS;
    }
}
