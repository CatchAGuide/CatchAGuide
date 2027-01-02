<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a guide's own cancellation terms (Trello #1024), 2–4 per guide. position 1 is the
 * earliest step; the last step has more_than_days_before = null and covers late cancellations
 * and no-shows. retain_percent is the share of the amount already paid that the guide keeps.
 */
class GuideCancellationTier extends Model
{
    protected $fillable = ['user_id', 'position', 'more_than_days_before', 'retain_percent'];

    protected $casts = [
        'position' => 'integer',
        'more_than_days_before' => 'integer',
        'retain_percent' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
