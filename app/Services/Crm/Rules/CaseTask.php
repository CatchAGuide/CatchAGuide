<?php

namespace App\Services\Crm\Rules;

/**
 * The task shown in a case's Next step box and in To do today. Rules are fixed in code (D12).
 */
final class CaseTask
{
    /**
     * @param  string  $key  Stable id, written to crm_activities.task_key when marked done.
     * @param  string  $keyword  Short text for the To do today list.
     * @param  string  $text  Full task text in the case.
     * @param  bool  $immediate  Shows in To do today as Immediate, whatever the follow-up.
     * @param  int|null  $followUpDaysWhenDone  Next follow-up after "Done", in calendar days (D8).
     */
    public function __construct(
        public readonly string $key,
        public readonly string $keyword,
        public readonly string $text,
        public readonly bool $immediate = false,
        public readonly ?int $followUpDaysWhenDone = null,
    ) {
    }
}
