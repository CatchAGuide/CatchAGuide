<?php

namespace App\Listeners\Crm;

use App\Services\Crm\CaseSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Legacy record saved → its case (CaseSync). Runs after the surrounding transaction commits, and a
 * CRM error is only reported: it never stops a booking, a request or a contact message (D1).
 * Registered for every model in config('crm.sources') by CrmServiceProvider.
 */
class SyncCrmCase
{
    public function __construct(private CaseSync $sync)
    {
    }

    public function __invoke(Model $record): void
    {
        if (! config('crm.enabled')) {
            return;
        }

        DB::afterCommit(function () use ($record) {
            try {
                $this->sync->sync($record);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
