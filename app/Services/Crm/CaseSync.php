<?php

namespace App\Services\Crm;

use App\Enums\Crm\ActivityType;
use App\Models\Crm\CrmCase;
use App\Services\Crm\Rules\CaseRulesRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Legacy record → case, one way (D1, D30). Runs after the legacy record was saved, so a CRM error
 * never stops a booking, and from the import command (D2). Finds the case by source, creates it
 * with a case number, or copies changed data and status into it. A status the case already has
 * is not logged again, so a CRM write-back doesn't show twice in the timeline.
 */
class CaseSync
{
    public function __construct(
        private CaseSources $sources,
        private CaseNumberGenerator $numbers,
        private CaseRulesRegistry $rules,
        private CaseWorkflow $workflow,
    ) {
    }

    /**
     * @return CrmCase|null null when no adapter handles this record type
     */
    public function sync(Model $record): ?CrmCase
    {
        $adapter = $this->sources->forRecord($record);
        if ($adapter === null) {
            return null;
        }

        return DB::transaction(function () use ($adapter, $record) {
            $case = CrmCase::query()
                ->where('source_type', $adapter->sourceType())
                ->where('source_id', $record->getKey())
                ->lockForUpdate()
                ->first();

            $attributes = $adapter->caseAttributes($record);
            $status = $adapter->statusFor($record, $case);

            if ($case === null) {
                $case = new CrmCase($attributes + [
                    'source_type' => $adapter->sourceType(),
                    'source_id' => $record->getKey(),
                ]);
                $case->case_number = $this->numbers->generate($record->created_at ?? null);
                $case->status = $status;
                $case->status_changed_at = Carbon::now();
                $case->follow_up_date = $this->rules->for($case->product_type)->followUpOnEntry($case, $status);
                $case->save();

                $this->workflow->log($case, ActivityType::Status, null, meta: ['from' => null, 'to' => $status->value]);
                $adapter->afterCaseCreated($record, $case);

                return $case;
            }

            $case->fill($attributes);
            if ($case->status !== $status) {
                $from = $case->status;
                $case->status = $status;
                $case->status_changed_at = Carbon::now();
                $case->follow_up_date = $this->rules->for($case->product_type)->followUpOnEntry($case, $status);
                $case->save();
                $this->workflow->log($case, ActivityType::Status, null, meta: ['from' => $from->value, 'to' => $status->value]);
            } elseif ($case->isDirty()) {
                $case->save();
            }

            return $case;
        });
    }
}
