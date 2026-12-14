<?php

namespace App\Services\Guide\Area;

use App\Enums\DoneReason;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Services\Booking\BookingStatusHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Guide Area › Vouchers (page and API): a guide's gift voucher orders with Paid / Sent flags,
 * or a single "not completed" cancel. The admin status (open / in process / done) follows:
 * cancelled → done (not completed), both paid+sent → done (booked), one flag → in process,
 * none → open.
 */
class GuideVoucherService
{
    public const PER_PAGE = 15;

    public const FILTER_ALL = 'all';
    public const FILTER_TODO = 'todo';
    public const FILTER_DONE = 'done';
    public const FILTER_CANCELLED = 'cancelled';

    public const FILTERS = [self::FILTER_ALL, self::FILTER_TODO, self::FILTER_DONE, self::FILTER_CANCELLED];

    public function __construct(private readonly BookingStatusHistory $history) {}

    public function paginate(User $guide, string $filter = self::FILTER_ALL, string $search = '', int $perPage = self::PER_PAGE, string $pageName = 'page'): LengthAwarePaginator
    {
        return $this->filtered($this->query($guide, $search), $filter)
            ->latest()
            ->paginate($perPage, ['*'], $pageName)
            ->withQueryString();
    }

    /** Orders that still need Paid or Sent, oldest first (Bookings › New & open, Overview). */
    public function open(User $guide, ?int $limit = null): Collection
    {
        return $this->filtered($this->query($guide, ''), self::FILTER_TODO)
            ->oldest()
            ->when($limit, fn (Builder $q) => $q->limit($limit))
            ->get();
    }

    /** @return array{all: int, todo: int, done: int, cancelled: int} */
    public function counts(User $guide, string $search = ''): array
    {
        $row = $this->query($guide, $search)
            ->selectRaw(
                'COUNT(*) AS total, '
                .'SUM(CASE WHEN is_cancelled = 1 THEN 1 ELSE 0 END) AS cancelled, '
                .'SUM(CASE WHEN is_cancelled = 0 AND is_paid = 1 AND is_sent = 1 THEN 1 ELSE 0 END) AS finished'
            )
            ->toBase()
            ->first();

        $total = (int) ($row->total ?? 0);
        $done = (int) ($row->finished ?? 0);
        $cancelled = (int) ($row->cancelled ?? 0);

        return [
            self::FILTER_ALL => $total,
            self::FILTER_TODO => $total - $done - $cancelled,
            self::FILTER_DONE => $done,
            self::FILTER_CANCELLED => $cancelled,
        ];
    }

    /**
     * Sets Paid and/or Sent (null leaves a flag as it is) and moves the admin status along.
     * Cancelled orders stay as they are — use cancel() instead.
     */
    public function mark(VoucherOrder $order, ?bool $paid = null, ?bool $sent = null): VoucherOrder
    {
        if ($order->is_cancelled) {
            return $order;
        }

        DB::transaction(function () use ($order, $paid, $sent) {
            $attributes = [];
            if ($paid !== null && $paid !== (bool) $order->is_paid) {
                $attributes += ['is_paid' => $paid, 'paid_at' => $paid ? now() : null];
            }
            if ($sent !== null && $sent !== (bool) $order->is_sent) {
                $attributes += ['is_sent' => $sent, 'sent_at' => $sent ? now() : null];
            }
            if ($attributes === []) {
                return;
            }

            $order->forceFill($attributes)->save();

            $status = match (true) {
                $order->is_paid && $order->is_sent => VoucherOrder::STATUS_DONE,
                $order->is_paid || $order->is_sent => VoucherOrder::STATUS_IN_PROCESS,
                default => VoucherOrder::STATUS_OPEN,
            };
            $this->history->change(
                $order,
                $status,
                null,
                $status === VoucherOrder::STATUS_DONE ? null : 'guide_area',
                $status === VoucherOrder::STATUS_DONE ? DoneReason::Booked : null,
            );
        });

        return $order->refresh();
    }

    /**
     * Marks the order as not completed (nicht zustande gekommen). One guide action covers
     * not paid / withdrawn / cancelled by mutual agreement — no separate reason pick.
     */
    public function cancel(VoucherOrder $order): VoucherOrder
    {
        if ($order->is_cancelled) {
            return $order;
        }

        DB::transaction(function () use ($order) {
            $order->forceFill([
                'is_cancelled' => true,
                'cancelled_at' => now(),
            ])->save();

            $this->history->change(
                $order,
                VoucherOrder::STATUS_DONE,
                null,
                null,
                DoneReason::NotCompleted,
            );
        });

        return $order->refresh();
    }

    private function query(User $guide, string $search): Builder
    {
        $search = trim($search);

        return VoucherOrder::orders()
            ->where('guide_id', $guide->id)
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('public_id', $search)
                ->orWhere(fn (Builder $s) => $s->search($search))));
    }

    private function filtered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            self::FILTER_TODO => $query
                ->where('is_cancelled', false)
                ->where(fn (Builder $q) => $q->where('is_paid', false)->orWhere('is_sent', false)),
            self::FILTER_DONE => $query
                ->where('is_cancelled', false)
                ->where('is_paid', true)
                ->where('is_sent', true),
            self::FILTER_CANCELLED => $query->where('is_cancelled', true),
            default => $query,
        };
    }
}
