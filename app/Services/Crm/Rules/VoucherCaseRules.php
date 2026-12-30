<?php

namespace App\Services\Crm\Rules;

use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use App\Models\VoucherOrder;
use App\Services\Crm\CaseSources;
use App\Services\Sales\SalesFormat;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Voucher rules (plan v2, Phase 6). Booked (an order, or a converted request): follow-up +3 days
 * and "Ask the guide: paid and sent?" every 3 days while either tick is open. Suggestions sent
 * (requests): follow-up +3 days, first reminder, then calls. Completed: the commission invoice to
 * the guide, then the payment check.
 */
class VoucherCaseRules extends SharedCaseRules
{
    public const TASK_ASK_GUIDE = 'ask_guide';

    public const ASK_GUIDE_DAYS = 3;

    public function __construct(private CaseSources $sources)
    {
    }

    public function followUpOnEntry(CrmCase $case, CaseStatus $status): ?CarbonInterface
    {
        return match ($status) {
            CaseStatus::Booked => Carbon::today()->addDays(self::ASK_GUIDE_DAYS),
            CaseStatus::OfferSent => Carbon::today()->addDays(self::REMINDER_DAYS),
            default => parent::followUpOnEntry($case, $status),
        };
    }

    protected function tasksFor(CrmCase $case, array $doneTaskKeys): array
    {
        return match ($case->status) {
            CaseStatus::Booked => $this->askGuideTasks($case),
            CaseStatus::OfferSent => $this->reminderTasks($case),
            default => parent::tasksFor($case, $doneTaskKeys),
        };
    }

    public function commissionLabel(CrmCase $case): ?string
    {
        $order = $this->order($case);
        if ($order === null || (float) $order->commission_amount <= 0) {
            return null;
        }

        return SalesFormat::money((float) $order->commission_amount, App::getLocale());
    }

    /**
     * @return list<CaseTask>
     */
    private function askGuideTasks(CrmCase $case): array
    {
        $order = $this->order($case);
        if (! $this->isDue($case) || ($order !== null && $order->is_paid && $order->is_sent)) {
            return [];
        }

        return [$this->task(self::TASK_ASK_GUIDE, followUpDays: self::ASK_GUIDE_DAYS, repeatable: true)];
    }

    private function order(CrmCase $case): ?VoucherOrder
    {
        $record = $this->sources->recordOf($case);

        return $record instanceof VoucherOrder ? $record : null;
    }
}
