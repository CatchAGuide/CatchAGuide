<?php

namespace App\Contracts\Crm;

use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use App\Services\Crm\Rules\CaseTask;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Hard-coded rules of one product (D12): which follow-up a step sets on entry and which task
 * the Next step box shows. Each product phase (3–7) adds its own implementation.
 */
interface CaseRules
{
    /**
     * Follow-up date set when the case enters this step; null = no follow-up.
     */
    public function followUpOnEntry(CrmCase $case, CaseStatus $status): ?CarbonInterface;

    /**
     * The first task whose condition is true, skipping tasks already marked done in this step.
     *
     * @param  list<string>  $doneTaskKeys
     */
    public function nextTask(CrmCase $case, array $doneTaskKeys): ?CaseTask;

    /**
     * Open cases of this product that may have an Immediate task without being due (for example
     * a guide running out of time). Null when the product has none.
     */
    public function immediateCandidates(): ?Builder;

    /**
     * CaG's commission shown in the case (D21), e.g. "€ 120,00"; null when not known yet.
     */
    public function commissionLabel(CrmCase $case): ?string;
}
