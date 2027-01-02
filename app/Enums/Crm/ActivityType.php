<?php

namespace App\Enums\Crm;

/**
 * Rows of crm_activities. Emails and legacy status history are read from their own logs.
 */
enum ActivityType: string
{
    case Note = 'note';
    case Call = 'call';
    case Status = 'status';
    case TaskDone = 'task_done';
    case FollowUp = 'follow_up';
    case Owner = 'owner';
    case Link = 'link';
    case Email = 'email';

    public function label(): string
    {
        return __('crm.activity.type.'.$this->value);
    }
}
