<?php

namespace App\Models;

use App\Contracts\Booking\HasStatusHistoryContract;
use App\Mail\BookingConfirmationMail;
use App\Mail\BookingConfirmationMailGuest;
use App\Mail\MailToCEO;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use App\Services\Booking\GuidingBookingStatusLogger;
use App\Traits\HasStatusHistory;
use Illuminate\Support\Facades\Mail;

class Booking extends Model implements HasStatusHistoryContract
{
    use HasFactory, HasStatusHistory;

    protected static function booted(): void
    {
        // Logged here because the status changes in many places (admin, guide, guest, expiry).
        static::updated(function (Booking $booking) {
            if ($booking->wasChanged('status')) {
                app(GuidingBookingStatusLogger::class)->log($booking, $booking->getOriginal('status'));
            }
        });
    }

    public static function statusOptions(): array
    {
        return [
            'pending' => __('admin.guiding_booking_status.pending'),
            'accepted' => __('admin.guiding_booking_status.accepted'),
            'rejected' => __('admin.guiding_booking_status.rejected'),
            'expired' => __('admin.guiding_booking_status.expired'),
            'cancelled' => __('admin.guiding_booking_status.cancelled'),
        ];
    }

    protected $casts = [
        // Effective booking terms when the guide confirmed (Trello #1024): BookingTermsSnapshot.
        'booking_terms' => 'array',
    ];

    protected $fillable = [
        'booking_number',
        'price',
        'cag_percent',
        'count_of_users',
        'is_paid',
        'guide_invoice_sent_at',
        'is_guide_billed',
        'guide_billed_at',
        'user_id',
        'guiding_id',
        'payment_id',
        'status',
        'blocked_event_id',
        'rating_id',
        'extras',
        'total_extra_price',
        'token',
        'book_date',
        'additional_information',
        'admin_comment',
        'phone',
        'phone_country_code',
        'email',
        'last_employee_id',
        'created_by_id',
        'created_source',
        'expires_at',
        'is_guest',
        'created_at',
        'updated_at',
        'alternative_dates',
        'parent_id',
        'is_reviewed',
    ];
    
    /**
     * The booking number shown to guides (Trello #1000). The CRM sets it once it's built; until
     * then it's empty and "#id" is shown.
     */
    public function displayNumber(): string
    {
        return filled($this->booking_number) ? (string) $this->booking_number : '#'.$this->id;
    }

    /**
     * bookings.user_id points to users.id when is_guest = 0 and to
     * user_guests.id when is_guest = 1. This conditional relation is only
     * safe for lazy access on a hydrated model. NEVER eager load it with
     * with('user') / load('user'): Eloquent resolves the relation on an
     * empty prototype model (is_guest = null), so every booking - guest
     * ones included - would be matched against the users table and guest
     * bookings would show a completely unrelated user whose users.id
     * happens to equal the user_guests.id. Eager load registeredUser and
     * guestUser instead; $booking->user will pick the right one.
     */
    public function user()
    {
        return $this->is_guest
            ? $this->guestUser()
            : $this->registeredUser();
    }

    /**
     * Registered customer (users table). Only meaningful when is_guest = 0.
     */
    public function registeredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Guest customer (user_guests table). Only meaningful when is_guest = 1.
     */
    public function guestUser(): BelongsTo
    {
        return $this->belongsTo(UserGuest::class, 'user_id');
    }

    /**
     * Make $booking->user reuse an eager-loaded registeredUser/guestUser
     * relation instead of running one query per booking.
     */
    public function getRelationValue($key)
    {
        if ($key === 'user' && ! $this->relationLoaded('user')) {
            $target = $this->is_guest ? 'guestUser' : 'registeredUser';

            if ($this->relationLoaded($target)) {
                return $this->getRelation($target);
            }
        }

        return parent::getRelationValue($key);
    }

    /**
     * Never queue-restore the conditional `user` relation.
     *
     * SerializesModels reloads relations via loadMissing(), which eager-loads
     * on an empty prototype (is_guest = null) and always hits the users table.
     * Guest bookings then show the wrong person (users.id == user_guests.id).
     */
    public function getQueueableRelations()
    {
        return array_values(array_filter(
            parent::getQueueableRelations(),
            static fn (string $relation) => $relation !== 'user' && ! str_starts_with($relation, 'user.')
        ));
    }

    /**
     * @return BelongsTo
     */
    public function guiding(): BelongsTo
    {
        return $this->belongsTo(Guiding::class);
    }

    /**
     * @return BelongsTo
     */
    public function blocked_event(): BelongsTo
    {
        return $this->belongsTo(BlockedEvent::class);
    }

    public function calendar_schedule(): BelongsTo
    {
        return $this->belongsTo(CalendarSchedule::class, 'blocked_event_id');
    }

    /**
     * Tours whose reservation date falls in the inclusive range: calendar_schedule.date,
     * blocked_event.from, or bookings.book_date (same rules as finance invoice reservation filter).
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public function scopeWhereReservationDateBetween(Builder $query, Carbon $from, Carbon $to): Builder
    {
        return $query->where(function ($q) use ($from, $to) {
            $q->whereHas('calendar_schedule', function ($sq) use ($from, $to) {
                $sq->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
            })->orWhereHas('blocked_event', function ($sq) use ($from, $to) {
                $sq->whereBetween('from', [$from, $to]);
            })->orWhereBetween('book_date', [$from, $to]);
        });
    }

    /**
     * @return BelongsTo
     */
    public function rating(): BelongsTo
    {
        return $this->belongsTo(Rating::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function isBookingOver()
    {
        // Check calendar_schedule first (new system)
        if($this->calendar_schedule){
            return Carbon::parse($this->calendar_schedule->date)->addDay()->isPast();
        }
        
        // Fallback to blocked_event (old system)
        if($this->blocked_event){
            return Carbon::parse($this->blocked_event->from)->addDay()->isPast();
        }
        
        return false;
    }

    public function getGuideSalary(): float
    {
        return $this->price - $this->cag_percent;
    }

    /**
     * Guest-facing booking total (tour base + extras).
     *
     * `price` already stores that total from checkout/BookingService; `total_extra_price` is only
     * the extras slice for breakdowns — do not add it again.
     */
    public function getGrossAmount(): float
    {
        return (float) ($this->price ?? 0);
    }

    /**
     * Tour base only (gross minus booked extras).
     */
    public function getBaseAmount(): float
    {
        return max(0.0, $this->getGrossAmount() - (float) ($this->total_extra_price ?? 0));
    }

    public function getGuideShareAmount(): float
    {
        return max(0.0, $this->getGrossAmount() - (float) ($this->cag_percent ?? 0));
    }

    public function getBookingDate()
    {
        if ($this->calendar_schedule) {
            return Carbon::parse($this->calendar_schedule->date);
        }
        
        if ($this->blocked_event) {
            return Carbon::parse($this->blocked_event->from);
        }
        
        if ($this->book_date) {
            return Carbon::parse($this->book_date);
        }
        
        return null;
    }

    public function getFormattedBookingDate($format = 'F j, Y')
    {
        $date = $this->getBookingDate();
        return $date ? $date->format($format) : null;
    }

    public function sendBookingConfirmationMail($phoneFromUser)
    {
        Mail::locale($this->guiding->user->language ?? app()->getLocale())->send(new BookingConfirmationMail($this->guiding, $this->guiding->user, $this->user, $this, $phoneFromUser));
    }

    public function sendBookingConfirmationMailGuest($phoneFromUser)
    {
        Mail::locale($this->user->language ?? app()->getLocale())->send(new BookingConfirmationMailGuest($this, $this->guiding, $this->guiding->user, $this->user, $phoneFromUser));
    }

    public function sendBookingMailToCEO()
    {
        Mail::send(new MailToCEO($this, $this->guiding, $this->guiding->user, $this->user));
    }

    /**
     * The booked extras as a list of arrays (extra_name, extra_total_price, …).
     *
     * `extras` is a PHP-serialized string. Some old rows were double-UTF-8-encoded during a charset
     * migration ("Köerpaket" stored as "KÃ¶erpaket"), so the string lengths in the payload no longer
     * match and a plain unserialize() throws. Repair those instead of failing the whole page.
     */
    public function extrasList(): array
    {
        $raw = $this->extras;

        if (is_array($raw)) {
            return $raw;
        }

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = self::unserializeQuietly($raw);

        if ($decoded === false && mb_check_encoding($raw, 'UTF-8')) {
            $decoded = self::unserializeQuietly(mb_convert_encoding($raw, 'ISO-8859-1', 'UTF-8'));
        }

        return is_array($decoded) ? $decoded : [];
    }

    private static function unserializeQuietly(string $value): mixed
    {
        set_error_handler(static fn () => true);

        try {
            return unserialize($value, ['allowed_classes' => false]);
        } finally {
            restore_error_handler();
        }
    }

    public function getTotalExtraPrice(){
        $prices = unserialize($this->extras);

        $total = 0;
        if($this->extras){
            $prices = unserialize($this->extras);
            foreach($prices as $price){
            }
            
        }
    }

    public function employee(): BelongsTo{
        return $this->belongsTo(Employee::class, 'last_employee_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_id');
    }

    public function financeItem(): MorphOne
    {
        return $this->morphOne(FinanceItem::class, 'billable');
    }

    /**
     * Check if this booking can be reviewed by the current user
     * 
     * @return bool
     */
    public function canBeReviewed(): bool
    {
        // Check if booking is over
        if (!$this->isBookingOver()) {
            return false;
        }

        // Check if already marked as reviewed
        if ($this->is_reviewed) {
            return false;
        }

        // Check if a review already exists for this booking
        $existingReview = Review::where('booking_id', $this->id)
            ->where('user_id', auth()->id())
            ->exists();

        if ($existingReview) {
            return false;
        }

        // Check if user has already rated this guide for this booking using the old rating system
        $existingRating = Rating::where('user_id', auth()->id())
            ->where('guide_id', $this->guiding->user_id)
            ->exists();

        if ($existingRating) {
            return false;
        }

        return true;
    }

    /**
     * Check if this booking has been reviewed
     * 
     * @return bool
     */
    public function hasBeenReviewed(): bool
    {
        if ($this->is_reviewed) {
            return true;
        }

        // Also check if a review exists in the reviews table
        return Review::where('booking_id', $this->id)->exists();
    }

    /**
     * Get the full phone number with country code
     * 
     * @return string
     */
    public function getFullPhoneNumber(): string
    {
        if ($this->phone_country_code && $this->phone) {
            return $this->phone_country_code . ' ' . $this->phone;
        }
        
        return $this->phone ?? '';
    }

    /**
     * Email for guest-facing booking notifications.
     * Prefer the booking snapshot email, then User / UserGuest via is_guest.
     */
    public function customerEmail(): ?string
    {
        if (is_string($this->email) && trim($this->email) !== '') {
            return trim($this->email);
        }

        $email = $this->user?->email;

        return is_string($email) && trim($email) !== '' ? trim($email) : null;
    }

    /**
     * Locale for guest-facing booking notifications.
     */
    public function customerLocale(): string
    {
        if (is_string($this->language) && $this->language !== '') {
            return $this->language;
        }

        $userLanguage = $this->user?->language ?? null;
        if (is_string($userLanguage) && $userLanguage !== '') {
            return $userLanguage;
        }

        return app()->getLocale();
    }
}
