<?php

namespace App\Enums;

/**
 * How a request set to "done" ended before the CRM steps (until 27 Dec 2026): the guest booked,
 * never answered, or (voucher orders) the guide reported it did not go ahead. Requests now store
 * the CRM step itself (App\Traits\HasCrmStatus); this only labels old status-history rows, which
 * carry it as their `reason`.
 */
enum DoneReason: string
{
    case Booked = 'booked';
    case NoReply = 'no_reply';
    case NotCompleted = 'not_completed';

    public function label(): string
    {
        return __('admin.done_reason.'.$this->value);
    }
}
