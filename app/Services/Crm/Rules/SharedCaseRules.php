<?php

namespace App\Services\Crm\Rules;

use App\Contracts\Crm\CaseRules;
use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The steps every product shares (plan v2): New is due immediately and has no task (D10);
 * Clarifying gets a follow-up after one day and the "Answer the customer" task; Completed gets a
 * follow-up after one day with the commission invoice, then the payment check every 7 days until
 * the case is set to Closed by hand (D20). Closed and Lost have no follow-up. Product rules
 * (Phases 3–7) extend this class.
 */
class SharedCaseRules implements CaseRules
{
    public const TASK_ANSWER_CUSTOMER = 'answer_customer';

    public const TASK_CREATE_INVOICE = 'create_invoice';

    public const TASK_CHECK_PAYMENT = 'check_payment';

    public const TASK_FIRST_REMINDER = 'first_reminder';

    public const TASK_CALL_CUSTOMER = 'call_customer';

    /** After the invoice task: when to check the payment. */
    public const INVOICE_FOLLOW_UP_DAYS = 14;

    /** After a payment check: the next one. */
    public const PAYMENT_FOLLOW_UP_DAYS = 7;

    /** Offer or suggestions sent: first reminder, and every reminder after it. */
    public const REMINDER_DAYS = 3;

    public function followUpOnEntry(CrmCase $case, CaseStatus $status): ?CarbonInterface
    {
        return match ($status) {
            CaseStatus::New => Carbon::today(),
            CaseStatus::Clarifying, CaseStatus::Completed => Carbon::today()->addDay(),
            default => null,
        };
    }

    public function nextTask(CrmCase $case, array $doneTaskKeys): ?CaseTask
    {
        foreach ($this->tasksFor($case, $doneTaskKeys) as $task) {
            if ($task->repeatable || ! in_array($task->key, $doneTaskKeys, true)) {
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
     * @param  list<string>  $doneTaskKeys
     * @return list<CaseTask>
     */
    protected function tasksFor(CrmCase $case, array $doneTaskKeys): array
    {
        return match ($case->status) {
            CaseStatus::Clarifying => [$this->task(self::TASK_ANSWER_CUSTOMER)],
            CaseStatus::Completed => $this->settlementTasks($case, $doneTaskKeys),
            default => [],
        };
    }

    /**
     * Completed: create the commission invoice (+14 days), then check the payment and send a
     * reminder (+7 days, again until the case is Closed).
     *
     * @param  list<string>  $doneTaskKeys
     * @return list<CaseTask>
     */
    protected function settlementTasks(CrmCase $case, array $doneTaskKeys): array
    {
        if (! in_array(self::TASK_CREATE_INVOICE, $doneTaskKeys, true)) {
            $commission = $this->commissionLabel($case);

            return [$this->task(
                self::TASK_CREATE_INVOICE,
                followUpDays: self::INVOICE_FOLLOW_UP_DAYS,
                text: $commission === null
                    ? __('crm.task.create_invoice.text')
                    : __('crm.task.create_invoice.text_with_amount', ['amount' => $commission]),
            )];
        }

        return $this->isDue($case)
            ? [$this->task(self::TASK_CHECK_PAYMENT, followUpDays: self::PAYMENT_FOLLOW_UP_DAYS, repeatable: true)]
            : [];
    }

    /**
     * Offer or suggestions sent, once the follow-up has come: the first reminder (call or plain
     * follow-up email), then calls, each +3 days, but never after $latest (1 day before the
     * offer's "Valid until").
     *
     * @return list<CaseTask>
     */
    protected function reminderTasks(CrmCase $case, ?CarbonInterface $latest = null): array
    {
        if (! $this->isDue($case)) {
            return [];
        }

        return [$this->task(
            $case->reminder_count === 0 ? self::TASK_FIRST_REMINDER : self::TASK_CALL_CUSTOMER,
            followUpDays: $this->cappedDays(self::REMINDER_DAYS, $latest),
            repeatable: true,
            countsAsReminder: true,
        )];
    }

    /**
     * $days from today, or fewer so the date is not after $latest (0 = today).
     */
    protected function cappedDays(int $days, ?CarbonInterface $latest): int
    {
        if ($latest === null) {
            return $days;
        }

        return max(0, min($days, (int) Carbon::today()->diffInDays($latest->copy()->startOfDay(), false)));
    }

    /**
     * Formatted commission for the invoice task, when the product knows it (camps, trips: 10 % of
     * the confirmed offer, D37). Null: the task text has no amount.
     */
    public function commissionLabel(CrmCase $case): ?string
    {
        return null;
    }

    protected function isDue(CrmCase $case): bool
    {
        return $case->follow_up_date !== null && $case->follow_up_date->lte(Carbon::today());
    }

    /**
     * A task with its texts from crm.task.{key}.
     */
    protected function task(
        string $key,
        bool $immediate = false,
        ?int $followUpDays = null,
        bool $repeatable = false,
        bool $countsAsReminder = false,
        ?string $text = null,
    ): CaseTask {
        return new CaseTask(
            $key,
            __('crm.task.'.$key.'.keyword'),
            $text ?? __('crm.task.'.$key.'.text'),
            $immediate,
            $followUpDays,
            $repeatable,
            $countsAsReminder,
        );
    }
}
