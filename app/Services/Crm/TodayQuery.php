<?php

namespace App\Services\Crm;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\TodayPriority;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\Rules\CaseRulesRegistry;
use App\Services\Crm\Rules\CaseTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * To do today (plan v2, "Shared logic"): every open case that needs attention today, sorted
 * Immediate → Overdue → New → Due today. Cases without a follow-up don't appear (D9), unless the
 * product's rules give them an Immediate task.
 */
class TodayQuery
{
    public const FILTERS = ['all', 'overdue', 'new', 'action', 'today'];

    public function __construct(
        private CaseRulesRegistry $rules,
        private CaseWorkflow $workflow,
    ) {
    }

    /**
     * @return array{rows: Collection<int, array{case: CrmCase, priority: TodayPriority, task: ?CaseTask}>,
     *     counts: array<string, int>}
     */
    public function get(Employee $me, string $filter = 'all', bool $mine = false): array
    {
        $today = Carbon::today();
        $cases = $this->candidates($today);

        if ($mine) {
            $cases = $cases->filter(fn (CrmCase $case) => $case->owner_id === null || $case->owner_id === $me->id);
        }

        $done = $this->workflow->doneTaskKeysFor($cases);
        $rows = $cases
            ->map(function (CrmCase $case) use ($done, $today) {
                $task = $this->rules->for($case->product_type)->nextTask($case, $done[$case->id] ?? []);
                $priority = $this->priority($case, $task?->immediate ?? false, $today);

                return $priority === null ? null : ['case' => $case, 'priority' => $priority, 'task' => $task];
            })
            ->filter()
            ->sortBy([
                fn ($a, $b) => $a['priority']->value <=> $b['priority']->value,
                fn ($a, $b) => ($a['case']->follow_up_date?->timestamp ?? 0) <=> ($b['case']->follow_up_date?->timestamp ?? 0),
                fn ($a, $b) => $a['case']->id <=> $b['case']->id,
            ])
            ->values();

        $counts = ['all' => $rows->count()];
        foreach (TodayPriority::cases() as $priority) {
            $counts[$this->filterKey($priority)] = $rows->where('priority', $priority)->count();
        }

        if ($filter !== 'all' && in_array($filter, self::FILTERS, true)) {
            $rows = $rows->filter(fn ($row) => $this->filterKey($row['priority']) === $filter)->values();
        }

        return ['rows' => $rows, 'counts' => $counts];
    }

    /**
     * @return Collection<int, CrmCase>
     */
    private function candidates(Carbon $today): Collection
    {
        $limit = (int) config('crm.today_limit', 500);
        $cases = CrmCase::query()
            ->open()
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '<=', $today)
            ->with('owner:id,name')
            ->limit($limit)
            ->get()
            ->keyBy('id');

        foreach ($this->rules->all() as $rules) {
            $immediate = $rules->immediateCandidates();
            if ($immediate === null) {
                continue;
            }
            // Each rule set scopes its own statuses: a tour's "call the guest" is on a Lost case.
            $immediate->whereNotIn('id', $cases->keys())
                ->with('owner:id,name')
                ->limit($limit)
                ->get()
                ->each(fn (CrmCase $case) => $cases->put($case->id, $case));
        }

        return $cases->values();
    }

    private function priority(CrmCase $case, bool $immediate, Carbon $today): ?TodayPriority
    {
        if ($immediate) {
            return TodayPriority::Immediate;
        }
        $followUp = $case->follow_up_date;
        if ($followUp === null) {
            return null;
        }
        if ($followUp->lt($today)) {
            return TodayPriority::Overdue;
        }
        if (! $case->isOpened() || $case->status === CaseStatus::New) {
            return TodayPriority::New;
        }

        return $followUp->isSameDay($today) ? TodayPriority::DueToday : null;
    }

    private function filterKey(TodayPriority $priority): string
    {
        return $priority === TodayPriority::Immediate ? 'action' : $priority->key();
    }
}
