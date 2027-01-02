<?php

namespace App\Traits;

use App\Models\BookingStatusChange;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Status change log for an admin request (camp/trip bookings, contact requests, product reports).
 * Models using it implement App\Contracts\Booking\HasStatusHistoryContract; changes are written
 * through App\Services\Booking\BookingStatusHistory.
 */
trait HasStatusHistory
{
    public function statusChanges(): MorphMany
    {
        return $this->morphMany(BookingStatusChange::class, 'bookable')->latest('id');
    }

    public function latestStatusChange(): MorphOne
    {
        return $this->morphOne(BookingStatusChange::class, 'bookable')->latestOfMany();
    }

    /**
     * Label of the current status.
     */
    public function statusLabel(): string
    {
        $status = (string) ($this->status ?: 'open');
        return static::statusOptions()[$status] ?? $status;
    }
}
