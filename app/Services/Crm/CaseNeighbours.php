<?php

namespace App\Services\Crm;

use App\Models\Crm\CrmCase;
use Illuminate\Database\Eloquent\Builder;

/**
 * "3 of 15 · Previous · Next" on the case page: the case's place among its peers (open cases,
 * or the closed/lost ones of the same status), in the order of the All requests list.
 */
class CaseNeighbours
{
    /**
     * @return array{position: int, total: int, previous: ?CrmCase, next: ?CrmCase}
     */
    public function for(CrmCase $case): array
    {
        $newer = fn (Builder $q) => $q->where('created_at', '>', $case->created_at)
            ->orWhere(fn (Builder $q) => $q->where('created_at', $case->created_at)->where('id', '>', $case->id));
        $older = fn (Builder $q) => $q->where('created_at', '<', $case->created_at)
            ->orWhere(fn (Builder $q) => $q->where('created_at', $case->created_at)->where('id', '<', $case->id));

        return [
            'position' => $this->peers($case)->where($newer)->count() + 1,
            'total' => $this->peers($case)->count(),
            'previous' => $this->peers($case)->where($newer)->oldest('created_at')->oldest('id')->first(['id', 'case_number']),
            'next' => $this->peers($case)->where($older)->latest('created_at')->latest('id')->first(['id', 'case_number']),
        ];
    }

    private function peers(CrmCase $case): Builder
    {
        return $case->status->isOpen()
            ? CrmCase::query()->open()
            : CrmCase::query()->where('status', $case->status);
    }
}
