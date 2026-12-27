<?php

namespace App\Services\Crm;

use App\Models\Crm\CrmCase;
use App\Models\Employee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * All requests: every case with filters (product, status, owner, follow-up) and search by name,
 * email, phone or case number.
 */
class CaseListQuery
{
    public const PER_PAGE = 50;

    public const FOLLOW_UP_FILTERS = ['overdue', 'today', 'upcoming', 'none'];

    /**
     * @param  array{product?: ?string, status?: ?string, owner?: ?string, follow_up?: ?string, q?: ?string}  $filters
     */
    public function paginate(array $filters, Employee $me): LengthAwarePaginator
    {
        $today = Carbon::today()->toDateString();

        return CrmCase::query()
            ->with('owner:id,name')
            ->when($filters['product'] ?? null, fn (Builder $q, string $product) => $q->where('product_type', $product))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $status === 'open' ? $q->open() : $q->where('status', $status))
            ->when($filters['owner'] ?? null, fn (Builder $q, string $owner) => match ($owner) {
                'me' => $q->where('owner_id', $me->id),
                'none' => $q->whereNull('owner_id'),
                default => $q->where('owner_id', (int) $owner),
            })
            ->when($filters['follow_up'] ?? null, fn (Builder $q, string $followUp) => match ($followUp) {
                'overdue' => $q->whereDate('follow_up_date', '<', $today),
                'today' => $q->whereDate('follow_up_date', $today),
                'upcoming' => $q->whereDate('follow_up_date', '>', $today),
                'none' => $q->whereNull('follow_up_date'),
                default => $q,
            })
            ->when(filled($filters['q'] ?? null), fn (Builder $q) => $q->search($filters['q']))
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }
}
