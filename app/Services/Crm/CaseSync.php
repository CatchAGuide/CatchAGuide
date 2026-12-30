<?php

namespace App\Services\Crm;

use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Legacy record → case, one way (D1, D30). Runs after the legacy record was saved, so a CRM error
 * never stops a booking (SyncCrmCase observer), from the daily check and from the import command
 * (D2). Finds the case by source, creates it with a case number, or copies changed data and
 * status into it. A status the case already has is not logged again, so a CRM write-back doesn't
 * show twice in the timeline.
 */
class CaseSync
{
    public function __construct(
        private CaseSources $sources,
        private CaseNumberGenerator $numbers,
        private CaseWorkflow $workflow,
    ) {
    }

    /**
     * @param  bool  $import  From crm:import (D2): a new case's step counts from the record's last
     *     change, not from now, so old Lost bookings don't show up as Immediate today.
     * @param  CarbonInterface|null  $closedBefore  D2: a new Booked or Completed case of a record
     *     created before this date starts as Closed (paid); the team checks payments by hand.
     * @return CrmCase|null null when no adapter handles this record, or it gets no case
     */
    public function sync(Model $record, bool $import = false, ?CarbonInterface $closedBefore = null): ?CrmCase
    {
        $adapter = $this->sources->forRecord($record);
        if ($adapter === null || ! $adapter->syncs($record)) {
            return null;
        }

        return DB::transaction(function () use ($adapter, $record, $import, $closedBefore) {
            $case = CrmCase::query()
                ->where('source_type', $adapter->sourceType())
                ->where('source_id', $record->getKey())
                ->lockForUpdate()
                ->first();

            $attributes = $adapter->caseAttributes($record);
            $number = $attributes['case_number'] ?? null;
            $lostReason = $attributes['lost_reason'] ?? null;
            unset($attributes['case_number'], $attributes['lost_reason']);

            $status = $adapter->statusFor($record, $case);

            if ($case === null) {
                $case = new CrmCase($attributes + [
                    'source_type' => $adapter->sourceType(),
                    'source_id' => $record->getKey(),
                ]);
                $case->case_number = $this->usableNumber($number) ?? $this->numbers->generate($record->created_at ?? null);
                if ($record->created_at !== null) {
                    // "Received" is when the request came in, also for records imported later (D2).
                    $case->created_at = $record->created_at;
                }
                if ($closedBefore !== null && in_array($status, [CaseStatus::Booked, CaseStatus::Completed], true)
                    && $record->created_at !== null && $record->created_at->lt($closedBefore)) {
                    $status = CaseStatus::Closed;
                }
                $this->workflow->enterStatus($case, $status, $status === CaseStatus::Lost ? $lostReason : null, null);
                if ($import && ($changedAt = $record->updated_at ?? $record->created_at) !== null) {
                    $case->forceFill(['status_changed_at' => $changedAt])->save();
                }
                $adapter->afterCaseCreated($record, $case);

                return $case;
            }

            $case->fill($attributes);
            if ($case->status !== $status) {
                $this->workflow->enterStatus($case, $status, $status === CaseStatus::Lost ? $lostReason : null, null);
            } elseif ($case->isDirty()) {
                $case->save();
            }

            return $case;
        });
    }

    /**
     * A record's own number (bookings.booking_number) becomes the case number, unless another
     * case already has it.
     */
    private function usableNumber(?string $number): ?string
    {
        if ($number === null || $number === '' || ! $this->numbers->isValid($number)) {
            return null;
        }

        return CrmCase::query()->where('case_number', $number)->exists() ? null : $number;
    }
}
