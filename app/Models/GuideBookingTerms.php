<?php

namespace App\Models;

use App\Enums\BookingTermsMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guide's own booking terms (Trello #1024); one row per guide, created on the first save.
 * Read the terms that apply through BookingTermsResolver, never these columns directly: own
 * values stay stored while a card is switched back to the Catch A Guide standard.
 */
class GuideBookingTerms extends Model
{
    protected $table = 'guide_booking_terms';

    protected $fillable = [
        'user_id',
        'payment_terms_mode',
        'deposit_percent',
        'deposit_due_days_after_confirmation',
        'balance_due_days_before_tour',
        'cancellation_terms_mode',
    ];

    protected $casts = [
        'payment_terms_mode' => BookingTermsMode::class,
        'cancellation_terms_mode' => BookingTermsMode::class,
        'deposit_percent' => 'integer',
        'deposit_due_days_after_confirmation' => 'integer',
        'balance_due_days_before_tour' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
