<?php

namespace App\Services\Crm\Rules;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Models\Crm\CrmCase;

/**
 * Contact rules (plan v2, Phase 7). Clarifying: from a product page → answer and approve the
 * assigned product; from the general form → answer and assign a product. The hand-over closes the
 * contact case (ContactHandover); Closed and Lost have no follow-up.
 */
class ContactCaseRules extends SharedCaseRules
{
    public const TASK_APPROVE_PRODUCT = 'approve_product';

    public const TASK_ASSIGN_PRODUCT = 'assign_product';

    protected function tasksFor(CrmCase $case, array $doneTaskKeys): array
    {
        if ($case->status !== CaseStatus::Clarifying) {
            return [];
        }

        return [$this->task($case->process_type === ProcessType::ProductPage ? self::TASK_APPROVE_PRODUCT : self::TASK_ASSIGN_PRODUCT)];
    }
}
