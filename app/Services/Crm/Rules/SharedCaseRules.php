<?php

namespace App\Services\Crm\Rules;

use App\Contracts\Crm\CaseRules;
use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The steps every product with a New start shares (plan v2): New is due immediately and has no
 * task (D10); Clarifying gets a follow-up after one day and the "Answer the customer" task.
 * Closed and Lost have no follow-up. Product rules (Phases 3–7) extend this class.
 */
class SharedCaseRules implements CaseRules
{
    public const TASK_ANSWER_CUSTOMER = 'answer_customer';

    public function followUpOnEntry(CrmCase $case, CaseStatus $status): ?CarbonInterface
    {
        return match ($status) {
            CaseStatus::New => Carbon::today(),
            CaseStatus::Clarifying => Carbon::today()->addDay(),
            default => null,
        };
    }

    public function nextTask(CrmCase $case, array $doneTaskKeys): ?CaseTask
    {
        foreach ($this->tasksFor($case) as $task) {
            if (! in_array($task->key, $doneTaskKeys, true)) {
                return $task;
            }
        }

        return null;
    }

    public function immediateCandidates(): ?Builder
    {
        return null;
    }

    /**
     * Tasks of the case's current step whose condition is true, in priority order.
     *
     * @return list<CaseTask>
     */
    protected function tasksFor(CrmCase $case): array
    {
        if ($case->status === CaseStatus::Clarifying) {
            return [new CaseTask(
                self::TASK_ANSWER_CUSTOMER,
                __('crm.task.answer_customer.keyword'),
                __('crm.task.answer_customer.text'),
            )];
        }

        return [];
    }
}
