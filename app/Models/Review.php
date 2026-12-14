<?php

namespace App\Models;

use App\Models\Scopes\ExcludeAutomaticReviews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\Cacheable;

class Review extends Model
{
    use HasFactory, Cacheable;

    protected $fillable = [
        'comment',
        'overall_score',
        'guide_score',
        'region_water_score',
        'grandtotal_score',
        'user_id',
        'guide_id',
        'booking_id',
        'guiding_id',
        'is_automatic',
    ];

    protected $casts = [
        'is_automatic' => 'boolean',
        'seen_by_guide_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new ExcludeAutomaticReviews());
    }

    /**
     * Include automatic reviews again (admin only; they are hidden from the public site and ratings).
     */
    public static function withAutomatic(): Builder
    {
        return static::query()->withoutGlobalScope(ExcludeAutomaticReviews::class);
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($review) {
            $review->grandtotal_score = ($review->overall_score + $review->guide_score + $review->region_water_score) / 3;
        });
    }

    public function user()
    {
        return $this->belongsTo(
            $this->booking?->is_guest ? UserGuest::class : User::class,
            'user_id'
        );
    }

    public function guide()
    {
        return $this->belongsTo(User::class)->whereVerifiedGuide();
    }

    /**
     * Guide user without verified-guide scope (for admin listings).
     */
    public function reviewedGuide()
    {
        return $this->belongsTo(User::class, 'guide_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function guiding()
    {
        return $this->belongsTo(Guiding::class);
    }

    /**
     * Newest review first (created_at, then id as a tiebreaker).
     */
    public function scopeNewestFirst($query)
    {
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }
}
