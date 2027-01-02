<?php

namespace App\Services\Backoffice\Lists;

use App\Models\Booking;
use App\Services\Booking\BookingStatusHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Backoffice › Bookings › Tours: server-side filters and paging (the old page loads every booking).
 */
class TourBookingList
{
    public const STATUSES = ['pending', 'accepted', 'rejected', 'cancelled', 'expired'];

    public const CHECKOUTS = ['guest', 'account'];

    public const BILLING = ['to_bill', 'billed'];

    public function __construct(private BookingStatusHistory $history)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $filters = ListRequest::from($request, self::STATUSES, ['checkout' => self::CHECKOUTS, 'billing' => self::BILLING]);

        $bookings = $this->filtered($filters)
            ->when($filters->status, fn (Builder $q, string $status) => $q->where('status', $status))
            ->with(['employee', 'user', 'guiding.user', 'blocked_event', 'calendar_schedule', 'latestStatusChange.employee'])
            ->orderByDesc('created_at')
            ->paginate($filters->perPage)
            ->withQueryString();

        $counts = $this->filtered($filters)
            ->selectRaw('LOWER(COALESCE(status, "")) as s, COUNT(*) as c')
            ->groupBy('s')
            ->pluck('c', 's')
            ->all();

        return [
            'bookings' => $bookings,
            'statusSummaries' => $bookings->getCollection()->mapWithKeys(fn (Booking $b) => [$b->id => $this->history->summary($b)]),
            'filters' => $filters,
            'statusCounts' => $counts,
            'statuses' => self::STATUSES,
        ];
    }

    /** Every filter but the status, so the status pills can show their counts. */
    private function filtered(ListRequest $filters): Builder
    {
        return Booking::query()
            ->when($filters->q !== '', function (Builder $q) use ($filters) {
                $like = $filters->like();
                $q->where(function (Builder $w) use ($filters, $like) {
                    if (ctype_digit($filters->q)) {
                        $w->where('id', (int) $filters->q);
                    }
                    $w->orWhere('booking_number', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhereHas('user', fn (Builder $u) => $this->personLike($u, $like)->orWhere('email', 'like', $like))
                        ->orWhereHas('guiding', fn (Builder $g) => $g->where('title', 'like', $like)
                            ->orWhereHas('user', fn (Builder $u) => $this->personLike($u, $like)));
                });
            })
            ->when($filters->get('checkout') === 'guest', fn (Builder $q) => $q->where('is_guest', true))
            ->when($filters->get('checkout') === 'account', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('is_guest', false)->orWhereNull('is_guest')))
            ->when($filters->get('billing') === 'to_bill', fn (Builder $q) => $q->where('status', 'accepted')->whereDate('book_date', '<', now())->where(fn (Builder $w) => $w->where('is_guide_billed', false)->orWhereNull('is_guide_billed')))
            ->when($filters->get('billing') === 'billed', fn (Builder $q) => $q->where('is_guide_billed', true));
    }

    /** First name, last name or "first last" (a full name typed into the search). */
    private function personLike(Builder $user, string $like): Builder
    {
        return $user->where(fn (Builder $w) => $w->where('firstname', 'like', $like)
            ->orWhere('lastname', 'like', $like)
            ->orWhereRaw("CONCAT_WS(' ', firstname, lastname) LIKE ?", [$like]));
    }
}
