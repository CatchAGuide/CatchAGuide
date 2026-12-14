<?php

namespace App\Enums;

use Illuminate\Support\Collection;

/**
 * How a request that was set to "done" ended: the guest booked, never answered, or
 * (voucher orders) the guide reported it did not go ahead.
 * Stored in the request's `done_reason` column and as the `reason` of its status change.
 */
enum DoneReason: string
{
    case Booked = 'booked';
    case NoReply = 'no_reply';
    /** Guide Area voucher order: not paid / withdrawn / cancelled by agreement. */
    case NotCompleted = 'not_completed';

    public function label(): string
    {
        return __('admin.done_reason.'.$this->value);
    }

    public function hint(): string
    {
        return __('admin.done_reason.'.$this->value.'_hint');
    }

    public function icon(): string
    {
        return match ($this) {
            self::Booked => 'fa-check-circle',
            self::NoReply => 'fa-comment-slash',
            self::NotCompleted => 'fa-times-circle',
        };
    }

    /** Camp / trip / contact / voucher-request outcomes in the admin status menu. */
    public static function requestOutcomes(): array
    {
        return [self::Booked, self::NoReply];
    }

    /** Tour voucher orders the guide settles in Guide Area. */
    public static function voucherOrderOutcomes(): array
    {
        return [self::Booked, self::NotCompleted];
    }

    /**
     * Booked / no-reply counts of a list of requests and the share that booked.
     *
     * @param  Collection<int, \Illuminate\Database\Eloquent\Model>  $requests
     * @return array{booked: int, no_reply: int, rate: int|null}
     */
    public static function breakdown(Collection $requests): array
    {
        $booked = $requests->where('status', 'done')->where('done_reason', self::Booked->value)->count();
        $noReply = $requests->where('status', 'done')->where('done_reason', self::NoReply->value)->count();
        $decided = $booked + $noReply;

        return [
            'booked' => $booked,
            'no_reply' => $noReply,
            'rate' => $decided > 0 ? (int) round($booked / $decided * 100) : null,
        ];
    }
}
