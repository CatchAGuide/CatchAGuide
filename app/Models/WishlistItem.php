<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved listing ("Favourites"): exactly one of guiding_id (tour), camp_id or trip_id is set.
 */
class WishlistItem extends Model
{
    /** Listing type => column. */
    public const TYPES = [
        'tour' => 'guiding_id',
        'camp' => 'camp_id',
        'trip' => 'trip_id',
    ];

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'guiding_id',
        'camp_id',
        'trip_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guiding(): BelongsTo
    {
        return $this->belongsTo(Guiding::class);
    }

    public function camp(): BelongsTo
    {
        return $this->belongsTo(Camp::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** 'tour', 'camp' or 'trip'. */
    public function type(): string
    {
        foreach (self::TYPES as $type => $column) {
            if ($this->{$column} !== null) {
                return $type;
            }
        }

        return 'tour';
    }

    /** "tour:12": the key the hearts on listing cards use. */
    public function key(): string
    {
        return $this->type().':'.(int) $this->{self::TYPES[$this->type()]};
    }
}
