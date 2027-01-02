<?php

namespace App\Services\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmActivity;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\Rules\CaseRulesRegistry;
use App\Services\Crm\Rules\CaseTask;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What the team does in a case (plan v2, "Shared logic"): open it, change its status, move the
 * follow-up, change the owner, log notes and calls, mark the task done. Every change is written to
 * the activity log with time and person. A status change also writes to the legacy record (D30).
 */
class CaseWorkflow
{
    public function __construct(
        private CaseRulesRegistry $rules,
        private CaseSources $sources,
    ) {
    }

    /**
     * First opening (D10, D15): whoever opens the case first becomes its owner if it has none,
     * and a New case moves to Clarifying.
     */
    public function open(CrmCase $case, Employee $by): CrmCase
    {
        if ($case->isOpened()) {
            return $case;
        }

        return DB::transaction(function () use ($case, $by) {
            $case->opened_at = Carbon::now();
            if ($case->owner_id === null) {
                $this->setOwner($case, $by, $by);
            }
            $case->save();

            if ($case->status === CaseStatus::New) {
                $this->changeStatus($case, CaseStatus::Clarifying, $by);
            }

            return $case;
        });
    }

    /**
     * Manual or rule-driven status change. Lost needs a reason (D14); reopening a Lost case is
     * allowed and sends nothing by itself (D32).
     */
    public function changeStatus(CrmCase $case, CaseStatus $to, ?Employee $by, ?string $reason = null): CrmCase
    {
        $from = $case->status;
        if ($from === $to) {
            return $case;
        }

        $reason = $reason !== null ? trim($reason) : null;
        if ($to === CaseStatus::Lost && ($reason === null || $reason === '')) {
            throw new InvalidArgumentException('A lost case needs a reason.');
        }

        return DB::transaction(function () use ($case, $to, $by, $reason) {
            $this->enterStatus($case, $to, $reason, $by);

            // The case is saved first, so the sync that follows the legacy write finds it unchanged.
            // An adapter that can't write this step throws CaseStatusNotWritable: all of it rolls back.
            $record = $this->sources->recordOf($case);
            if ($record !== null) {
                $this->sources->forType($case->source_type)->writeStatus($record, $to, $by, $reason);
            }

            return $case;
        });
    }

    /**
     * Moves the case into a step and logs it: the step's follow-up from the rules, the reminder
     * count back to 0, the lost reason kept only on Lost. Used by changeStatus() and by CaseSync
     * (a change that came from the legacy record, $by null). Writes nothing to the legacy record.
     */
    public function enterStatus(CrmCase $case, CaseStatus $to, ?string $reason, ?Employee $by): void
    {
        $from = $case->exists ? $case->getOriginal('status') : null;
        $from = $from instanceof CaseStatus ? $from : CaseStatus::tryFrom((string) $from);

        $case->status = $to;
        $case->status_changed_at = Carbon::now();
        $case->lost_reason = $to === CaseStatus::Lost ? $reason : null;
        $case->reminder_count = 0;
        $case->follow_up_date = $this->rules->for($case->product_type)->followUpOnEntry($case, $to);
        $case->save();

        $this->log($case, ActivityType::Status, $by, $reason ?: null, meta: [
            'from' => $from?->value,
            'to' => $to->value,
        ]);
    }

    public function setFollowUp(CrmCase $case, ?CarbonInterface $date, Employee $by): CrmCase
    {
        $old = $case->follow_up_date?->toDateString();
        $new = $date?->toDateString();
        if ($old === $new) {
            return $case;
        }

        $case->follow_up_date = $new;
        $case->save();
        $this->log($case, ActivityType::FollowUp, $by, meta: ['from' => $old, 'to' => $new]);

        return $case;
    }

    public function assignOwner(CrmCase $case, ?Employee $owner, Employee $by): CrmCase
    {
        if ($case->owner_id === $owner?->id) {
            return $case;
        }

        $this->setOwner($case, $owner, $by);
        $case->save();

        return $case;
    }

    public function addNote(CrmCase $case, ActivityType $type, string $body, Employee $by): CrmActivity
    {
        if (! in_array($type, [ActivityType::Note, ActivityType::Call], true)) {
            throw new InvalidArgumentException('Only notes and calls can be added by hand.');
        }

        return $this->log($case, $type, $by, trim($body));
    }

    /**
     * "Done" in the Next step box: logs the task and sets the next follow-up from the rules.
     */
    public function completeTask(CrmCase $case, string $taskKey, Employee $by): CrmCase
    {
        $task = $this->nextTask($case);
        if ($task === null || $task->key !== $taskKey) {
            throw new InvalidArgumentException('This task is not the open task of the case.');
        }

        return DB::transaction(function () use ($case, $task, $by) {
            $this->log($case, ActivityType::TaskDone, $by, $task->text, taskKey: $task->key);
            if ($task->countsAsReminder) {
                $case->increment('reminder_count');
            }
            if ($task->followUpDaysWhenDone !== null) {
                $this->setFollowUp($case, Carbon::today()->addDays($task->followUpDaysWhenDone), $by);
            }

            return $case;
        });
    }

    public function nextTask(CrmCase $case): ?CaseTask
    {
        return $this->rules->for($case->product_type)->nextTask($case, $this->doneTaskKeys($case));
    }

    /**
     * Tasks marked done since the case entered its current step; a task returns when the case
     * comes back to the step.
     *
     * @return list<string>
     */
    public function doneTaskKeys(CrmCase $case): array
    {
        return $this->doneTaskKeysFor(collect([$case]))[$case->id] ?? [];
    }

    /**
     * Same as doneTaskKeys() for many cases in one query (To do today).
     *
     * @param  Collection<int, CrmCase>  $cases
     * @return array<int, list<string>> keyed by case id
     */
    public function doneTaskKeysFor(Collection $cases): array
    {
        if ($cases->isEmpty()) {
            return [];
        }

        $since = $cases->mapWithKeys(fn (CrmCase $case) => [$case->id => $case->status_changed_at]);
        $keys = [];

        CrmActivity::query()
            ->whereIn('case_id', $since->keys())
            ->where('type', ActivityType::TaskDone->value)
            ->whereNotNull('task_key')
            ->get(['case_id', 'task_key', 'created_at'])
            ->each(function (CrmActivity $row) use ($since, &$keys) {
                $changedAt = $since[$row->case_id] ?? null;
                if ($changedAt === null || $row->created_at->greaterThanOrEqualTo($changedAt)) {
                    $keys[$row->case_id][] = $row->task_key;
                }
            });

        return $keys;
    }

    public function log(
        CrmCase $case,
        ActivityType $type,
        ?Employee $by,
        ?string $body = null,
        array $meta = [],
        ?string $taskKey = null,
    ): CrmActivity {
        return $case->activities()->create([
            'type' => $type,
            'task_key' => $taskKey,
            'body' => $body,
            'meta' => $meta ?: null,
            'employee_id' => $by?->id,
            'created_at' => Carbon::now(),
        ]);
    }

    private function setOwner(CrmCase $case, ?Employee $owner, Employee $by): void
    {
        $previous = $case->owner;
        $case->owner_id = $owner?->id;
        $case->setRelation('owner', $owner);

        $this->log($case, ActivityType::Owner, $by, meta: [
            'from' => $previous?->id,
            'from_name' => $previous?->name,
            'to' => $owner?->id,
            'to_name' => $owner?->name,
        ]);
    }
}
