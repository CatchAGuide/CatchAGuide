<?php

namespace App\Services\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use App\Services\Crm\Rules\SharedCaseRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * All requests: every case with filters (status, product, source, travel period, owner, follow-up),
 * search by name, email, phone or case number, and sortable columns (the mockup's list). Completed
 * cases can also be narrowed by wrap-up: commission invoice still to create, or already sent (D20:
 * sending it is a done task; payment is recorded by setting the case to Closed).
 */
class CaseListQuery
{
    public const PER_PAGE = 50;

    public const FOLLOW_UP_FILTERS = ['overdue', 'today', 'upcoming', 'none'];

    public const TRAVEL_FILTERS = ['past', 'this_month', 'next_3_months', 'later', 'none'];

    /** Wrap-up filter, only with the Completed status. */
    public const WRAP_UP_FILTERS = ['invoice_open', 'invoice_sent'];

    /** Sort key => column. The default is the newest first. */
    public const SORTS = [
        'case' => 'case_number',
        'customer' => 'customer_name',
        'product' => 'product_type',
        'travel' => 'travel_from',
        'status' => 'status',
        'follow_up' => 'follow_up_date',
        'owner' => 'owner_id',
        'created' => 'created_at',
    ];

    /**
     * @param  array{product?: ?string, status?: ?string, owner?: ?string, follow_up?: ?string, q?: ?string,
     *     channel?: ?string, travel?: ?string, wrap_up?: ?string, sort?: ?string, dir?: ?string}  $filters
     */
    public function paginate(array $filters, Employee $me): LengthAwarePaginator
    {
        $query = $this->withStatus($this->filtered($filters, $me), $filters)
            ->with('owner:id,name')
            ->when($this->wrapUp($filters), fn (Builder $q, string $wrapUp) => $this->applyWrapUp($q, $wrapUp));

        $sort = self::SORTS[$filters['sort'] ?? ''] ?? null;
        if ($sort) {
            $direction = ($filters['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            // Empty values (no date, no owner) go last either way.
            $query->orderByRaw("{$sort} is null")->orderBy($sort, $direction);
        }

        return $query->latest('created_at')->latest('id')->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * Cases per status under every filter but the status one, for the status pills.
     *
     * @return array<string, int> status value => count, plus 'open'
     */
    public function statusCounts(array $filters, Employee $me): array
    {
        $counts = $this->filtered($filters, $me)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
        $counts = array_replace(array_fill_keys(array_column(CaseStatus::cases(), 'value'), 0), $counts);
        $counts['open'] = array_sum(array_intersect_key($counts, array_flip(CaseStatus::openValues())));

        return $counts;
    }

    /**
     * Completed cases per wrap-up option (under every other filter), for the Wrap-up select.
     *
     * @return array<string, int> option => count, plus 'all'
     */
    public function wrapUpCounts(array $filters, Employee $me): array
    {
        if (($filters['status'] ?? null) !== CaseStatus::Completed->value) {
            return [];
        }
        $completed = fn () => $this->filtered($filters, $me)->where('status', CaseStatus::Completed->value);
        $counts = ['all' => $completed()->count()];
        foreach (self::WRAP_UP_FILTERS as $option) {
            $counts[$option] = $this->applyWrapUp($completed(), $option)->count();
        }

        return $counts;
    }

    /**
     * Cases per option of each filter select, under every other filter (status included) but that
     * select's own, as the mockup shows them ("Camp (4)").
     *
     * @return array{product: array<string, int>, channel: array<string, int>, travel: array<string, int>,
     *     follow_up: array<string, int>, owner: array<string, int>} owner keys: 'me', 'none' and employee ids
     */
    public function optionCounts(array $filters, Employee $me): array
    {
        $scoped = fn (string $select) => $this->withStatus($this->filtered(array_replace($filters, [$select => null]), $me), $filters);
        $grouped = fn (string $select, string $column) => $scoped($select)
            ->selectRaw("{$column} as option_key, count(*) as total")
            ->groupBy($column)
            ->pluck('total', 'option_key')
            ->map(fn ($total) => (int) $total)
            ->all();

        $owners = $grouped('owner', 'owner_id');
        $owners['me'] = $owners[$me->id] ?? 0;
        $owners['none'] = $owners[''] ?? 0;
        unset($owners['']);

        $travel = [];
        foreach (self::TRAVEL_FILTERS as $key) {
            $travel[$key] = $this->applyTravel($scoped('travel'), $key)->count();
        }
        $followUp = [];
        foreach (self::FOLLOW_UP_FILTERS as $key) {
            $followUp[$key] = $this->applyFollowUp($scoped('follow_up'), $key)->count();
        }

        return [
            'product' => $grouped('product', 'product_type'),
            'channel' => $grouped('channel', 'channel'),
            'travel' => $travel,
            'follow_up' => $followUp,
            'owner' => array_map('intval', $owners),
        ];
    }

    private function withStatus(Builder $query, array $filters): Builder
    {
        return $query->when($filters['status'] ?? null, fn (Builder $q, string $status) => $status === 'open' ? $q->open() : $q->where('status', $status));
    }

    private function applyTravel(Builder $query, string $travel): Builder
    {
        $today = Carbon::today();

        return match ($travel) {
            'past' => $query->whereDate('travel_from', '<', $today),
            'this_month' => $query->whereBetween('travel_from', [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()]),
            'next_3_months' => $query->whereBetween('travel_from', [$today, $today->copy()->addMonthsNoOverflow(3)->endOfDay()]),
            'later' => $query->whereDate('travel_from', '>', $today->copy()->addMonthsNoOverflow(3)),
            'none' => $query->whereNull('travel_from'),
            default => $query,
        };
    }

    private function applyFollowUp(Builder $query, string $followUp): Builder
    {
        $today = Carbon::today();

        return match ($followUp) {
            'overdue' => $query->whereDate('follow_up_date', '<', $today),
            'today' => $query->whereDate('follow_up_date', $today),
            'upcoming' => $query->whereDate('follow_up_date', '>', $today),
            'none' => $query->whereNull('follow_up_date'),
            default => $query,
        };
    }

    private function wrapUp(array $filters): ?string
    {
        $wrapUp = $filters['wrap_up'] ?? null;

        return ($filters['status'] ?? null) === CaseStatus::Completed->value && in_array($wrapUp, self::WRAP_UP_FILTERS, true) ? $wrapUp : null;
    }

    /** The invoice task counts only when it was done since the case became Completed. */
    private function applyWrapUp(Builder $query, string $wrapUp): Builder
    {
        $invoiceDone = fn (Builder $activity) => $activity
            ->where('type', ActivityType::TaskDone->value)
            ->where('task_key', SharedCaseRules::TASK_CREATE_INVOICE)
            ->whereColumn('crm_activities.created_at', '>=', 'crm_cases.status_changed_at');

        return $wrapUp === 'invoice_sent'
            ? $query->whereHas('activities', $invoiceDone)
            : $query->whereDoesntHave('activities', $invoiceDone);
    }

    private function filtered(array $filters, Employee $me): Builder
    {
        return CrmCase::query()
            ->when($filters['product'] ?? null, fn (Builder $q, string $product) => $q->where('product_type', $product))
            ->when($filters['channel'] ?? null, fn (Builder $q, string $channel) => $q->where('channel', $channel))
            ->when($filters['owner'] ?? null, fn (Builder $q, string $owner) => match ($owner) {
                'me' => $q->where('owner_id', $me->id),
                'none' => $q->whereNull('owner_id'),
                default => $q->where('owner_id', (int) $owner),
            })
            ->when($filters['follow_up'] ?? null, fn (Builder $q, string $followUp) => $this->applyFollowUp($q, $followUp))
            ->when($filters['travel'] ?? null, fn (Builder $q, string $travel) => $this->applyTravel($q, $travel))
            ->when(filled($filters['q'] ?? null), fn (Builder $q) => $q->search($filters['q']));
    }
}
