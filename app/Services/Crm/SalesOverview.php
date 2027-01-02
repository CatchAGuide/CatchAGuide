<?php

namespace App\Services\Crm;

use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use Illuminate\Support\Carbon;

/**
 * The sales tiles and the short "To do today" list on the backoffice dashboard. The mockup has no
 * dashboard page; these reuse its status colours and the To do today rules (TodayQuery).
 */
class SalesOverview
{
    public const TODAY_PREVIEW = 6;

    public function __construct(private TodayQuery $today)
    {
    }

    /**
     * @return array{byStatus: array<string, int>, overdue: int, dueToday: int, today: array, todayTotal: int}
     */
    public function for(Employee $me): array
    {
        $date = Carbon::today()->toDateString();

        $byStatus = CrmCase::query()
            ->open()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();

        $today = $this->today->get($me);

        return [
            'byStatus' => array_replace(array_fill_keys(CaseStatus::openValues(), 0), $byStatus),
            'overdue' => CrmCase::query()->open()->whereDate('follow_up_date', '<', $date)->count(),
            'dueToday' => CrmCase::query()->open()->whereDate('follow_up_date', $date)->count(),
            'today' => $today['rows']->take(self::TODAY_PREVIEW)->all(),
            'todayTotal' => $today['counts']['all'] ?? 0,
        ];
    }
}
