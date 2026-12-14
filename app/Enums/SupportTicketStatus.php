<?php

namespace App\Enums;

/**
 * A support ticket's state. Open = waiting for CaG (new, or the user wrote last); Answered = CaG
 * replied and waits for the user; Closed = done (a new message from the user opens it again).
 */
enum SupportTicketStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Closed = 'closed';

    public function label(): string
    {
        return __('guide_area.support.status.'.$this->value);
    }

    /** Pill colour in the Guide Area (ga-pill--*). */
    public function tone(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Answered => 'success',
            self::Closed => 'neutral',
        };
    }
}
