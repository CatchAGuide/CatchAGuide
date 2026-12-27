<?php

namespace App\Enums\Crm;

/**
 * Sort order of To do today (plan v2, "Shared logic"): the lower the number, the higher up.
 */
enum TodayPriority: int
{
    case Immediate = 1;
    case Overdue = 2;
    case New = 3;
    case DueToday = 4;

    public function key(): string
    {
        return match ($this) {
            self::Immediate => 'immediate',
            self::Overdue => 'overdue',
            self::New => 'new',
            self::DueToday => 'today',
        };
    }

    public function label(): string
    {
        return __('crm.today.priority.'.$this->key());
    }

    public function badge(): string
    {
        return match ($this) {
            self::Immediate => 'danger',
            self::Overdue => 'warning',
            self::New => 'primary',
            self::DueToday => 'info',
        };
    }
}
