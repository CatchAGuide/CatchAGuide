<?php

namespace App\Services\Backoffice\Lists;

use App\Enums\GuideStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Backoffice › Customers: accounts with search, role filter and paging (the old page loads every
 * user and one delete modal per row).
 */
class CustomerList
{
    public const ROLES = ['guide', 'pending', 'provider', 'customer'];

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $filters = ListRequest::from($request, self::ROLES);

        $customers = $this->role($this->search($filters), $filters->status)
            ->withCount('bookings')
            ->orderByDesc('id')
            ->paginate($filters->perPage)
            ->withQueryString();

        $counts = [];
        foreach (self::ROLES as $role) {
            $counts[$role] = $this->role($this->search($filters), $role)->count();
        }

        return [
            'customers' => $customers,
            'filters' => $filters,
            'roleCounts' => $counts,
            'total' => $this->search($filters)->count(),
        ];
    }

    private function search(ListRequest $filters): Builder
    {
        $query = User::query();
        if ($filters->q === '') {
            return $query;
        }
        $like = $filters->like();

        return $query->where(function (Builder $w) use ($filters, $like) {
            if (ctype_digit($filters->q)) {
                $w->where('id', (int) $filters->q);
            }
            $w->orWhere('firstname', 'like', $like)
                ->orWhere('lastname', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhereRaw("CONCAT_WS(' ', firstname, lastname) LIKE ?", [$like]);
        });
    }

    private function role(Builder $query, ?string $role): Builder
    {
        return match ($role) {
            'guide' => $query->whereVerifiedGuide(),
            'pending' => $query->where('guide_status', GuideStatus::PENDING),
            // Same order as the role badge: verified guide, then provider, else customer.
            'provider' => $this->notVerifiedGuide($query)->where('is_provider', true),
            'customer' => $this->notVerifiedGuide($query)->where(fn (Builder $q) => $q->where('is_provider', false)->orWhereNull('is_provider')),
            default => $query,
        };
    }

    /**
     * The opposite of whereVerifiedGuide(), written out so NULL columns count as "not a guide"
     * (a plain NOT (…) drops rows where guide_status is NULL).
     */
    private function notVerifiedGuide(Builder $query): Builder
    {
        return $query
            ->where(fn (Builder $q) => $q->whereNull('guide_status')->orWhere('guide_status', '!=', GuideStatus::VERIFIED))
            ->where(fn (Builder $q) => $q->whereNotNull('guide_status')->orWhereNull('is_guide')->orWhereNotIn('is_guide', [1, '1']));
    }
}
