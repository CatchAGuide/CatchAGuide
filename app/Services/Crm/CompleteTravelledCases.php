<?php

namespace App\Services\Crm;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Models\Crm\CrmCase;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The daily check (plan v2): a Booked tour, camp or trip whose travel date has passed becomes
 * Completed, which starts the invoice task the next day. Tours through the sync (Completed exists
 * only in the CRM, OP4); camps and trips through the workflow, so their request is completed too.
 */
class CompleteTravelledCases
{
    public function __construct(
        private CaseSources $sources,
        private CaseSync $sync,
        private CaseWorkflow $workflow,
    ) {
    }

    /**
     * @return int cases completed
     */
    public function run(): int
    {
        $completed = 0;

        CrmCase::query()
            ->where('status', CaseStatus::Booked->value)
            ->whereIn('product_type', [ProductType::Tour->value, ProductType::Camp->value, ProductType::Trip->value])
            ->whereNotNull('travel_to')
            ->whereDate('travel_to', '<', Carbon::today())
            ->orderBy('id')
            ->chunkById(200, function ($cases) use (&$completed) {
                foreach ($cases as $case) {
                    try {
                        $completed += $this->complete($case) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $completed;
    }

    private function complete(CrmCase $case): bool
    {
        if ($case->product_type === ProductType::Tour) {
            $record = $this->sources->recordOf($case);

            return $record !== null && $this->sync->sync($record)?->status === CaseStatus::Completed;
        }

        $this->workflow->changeStatus($case, CaseStatus::Completed, null);

        return true;
    }
}
