<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tour opened by its guide on one date, overriding the tour's season/weekday rules and the
 * guide's manual blocks for that date only (Guiding::getBlockedEvents). Bookings, requests,
 * busy days from a private calendar and the booking window / advance notice still apply.
 */
class TourDateOpening extends Model
{
    protected $fillable = ['guiding_id', 'user_id', 'date'];

    protected $casts = [
        'date' => 'date',
    ];

    public function guiding(): BelongsTo
    {
        return $this->belongsTo(Guiding::class);
    }
}
