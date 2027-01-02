<?php

namespace App\Models;

use App\Enums\AccountVerificationStatus;
use App\Enums\VoucherDesign;
use Auth;
use Bavix\Wallet\Traits\HasWallet;
use Bavix\Wallet\Interfaces\Wallet;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Services\Guide\GuideProfilePhotoService;
use App\Traits\Cacheable;
use App\Traits\HasGuideStatus;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, Cacheable, HasGuideStatus;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'firstname',
        'lastname',
        'email',
        'phone',
        'phone_country_code',
        'password',
        'is_active',
        'is_guide',
        'is_provider',
        'guide_status',
        'guide_type',
        'guide_submitted_at',
        'guide_verified_at',
        'user_information_id',
        'bar_allowed',
        'banktransfer_allowed',
        'paypal_allowed',
        'banktransferdetails',
        'paypaldetails',
        'merchant_id',
        'language',
        'taxId',
        'is_temp_password',
        'profil_image',
        'voucher_design',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'banktransfer_holder',
        'banktransfer_iban',
        'banktransfer_bic',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'guide_submitted_at' => 'datetime',
        'guide_verified_at' => 'datetime',
        'is_provider' => 'boolean',
        // Not fillable on purpose: set explicitly (admin / GuideProfileFormService).
        'guide_area_beta' => 'boolean',
        'banktransfer_holder' => 'encrypted',
        'banktransfer_iban' => 'encrypted',
        'banktransfer_bic' => 'encrypted',
        // Billing verification (Account & security); not fillable, set by GuideAccountService.
        'account_verification_status' => AccountVerificationStatus::class,
        'account_verified_at' => 'datetime',
        'account_type_changed_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'calendar_checked_at' => 'datetime',
    ];

    /**
     * Whether this guide gets the redesigned Guide Area (/guide/*) instead of the old
     * /profile/* guide pages: every guide, unless the global kill switch is off.
     */
    public function usesGuideArea(): bool
    {
        return (bool) config('guide_area.enabled')
            && $this->canViewGuideTools();
    }

    /**
     * The customer pages of /profile/* (overview, my bookings, favourites, account) in the
     * Guide Area design. Guides only get them while they use the Guide Area, so a guide is
     * never shown the new pages next to the old guide menu.
     */
    public function usesCustomerArea(): bool
    {
        return (bool) config('guide_area.customer_enabled')
            && (! $this->canViewGuideTools() || $this->usesGuideArea());
    }

    /**
     * Route name of this user's guide profile page: the new one for Guide Area guides,
     * the old one for everyone else.
     */
    public function guideProfileRouteName(): string
    {
        return $this->usesGuideArea() ? 'guide.area.profile' : 'profile.guide-profile';
    }

    public function guideTags(): HasMany
    {
        return $this->hasMany(GuideTag::class)->orderBy('position');
    }

    public function guideCertificates(): HasMany
    {
        return $this->hasMany(GuideCertificate::class);
    }

    public function isProvider(): bool
    {
        return (bool) $this->is_provider;
    }

    /**
     * @return BelongsTo
     */
    public function information(): BelongsTo
    {
        return $this->belongsTo(UserInformation::class, 'user_information_id');
    }

    /**
     * @return mixed
     */
    public function chats(): mixed
    {
        return Chat::where('user_id', $this->id)->orWhere('user_two_id', $this->id)->orderByDesc('created_at')->orderByDesc('last_message_at')->get();
    }

    /**
     * @return HasMany
     */
    public function chat_messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);

    }

    public function countunreadmessages()
    {
        $count = 0;
        foreach($this->chats() as $chat) {
            $messages = ChatMessage::where('read_at', NULL)->where('user_id', '!=', Auth::user()->id)->where('chat_id', $chat->id)->get();
            $count += count($messages);
        }
        return $count;
    }

    /**
     * @return HasMany
     */
    public function bookings(): HasMany
    {
        // bookings.user_id holds a user_guests.id when is_guest = 1, so the
        // guard prevents matching guest bookings whose guest id collides
        // with this user's id.
        return $this->hasMany(Booking::class)->where('is_guest', false);
    }

    /**
     * @return HasMany
     */
    public function given_ratings(): HasMany
    {
        return $this->hasMany(Rating::class, 'user_id');
    }

    /**
     * @return HasMany
     */
    public function received_ratings(): HasMany
    {
        return $this->hasMany(Rating::class, 'guide_id')->take(4);
    }

    public function hasratet($guideid)
    {
        $rating = Rating::where('user_id', auth::user()->id)->where('guide_id', $guideid)->first();
        if($rating){
            return true;
        }
        return false;
    }


    public function average_rating()
    {
        // Use already eager-loaded reviews if available
        $reviews = $this->relationLoaded('reviews') ? $this->reviews : Review::where('guide_id', $this->id)->with('booking', 'booking.registeredUser', 'booking.guestUser')->get();
        $reviews_count = $reviews->count();

        // Calculate average scores
        $average_overall_score = $reviews_count > 0 ? $reviews->avg('overall_score') : 0;
        $average_guide_score = $reviews_count > 0 ? $reviews->avg('guide_score') : 0;
        $average_region_water_score = $reviews_count > 0 ? $reviews->avg('region_water_score') : 0;
        $average_grandtotal_score = $reviews_count > 0 ? $reviews->avg('grandtotal_score') : 0;

        return $average_grandtotal_score;
    }

    public function reviews(){
        return $this->hasMany(Review::class,'guide_id','id');
    }

    /**
     * @return HasMany
     */
    public function guidings(): HasMany
    {
        return $this->hasMany(Guiding::class);
    }

    /**
     * @return HasMany
     */
    public function blocked_events(): HasMany
    {
        return $this->hasMany(BlockedEvent::class);
    }

    public function calendar_schedules(): HasMany
    {
        return $this->hasMany(CalendarSchedule::class);
    }

    /**
     * @return HasMany
     */
    public function icalFeeds(): HasMany
    {
        return $this->hasMany(ICalFeed::class);
    }

    /**
     * @return HasMany
     */
    public function userIcalFeeds(): HasMany
    {
        return $this->hasMany(UserICalFeed::class);
    }

    /**
     * @return HasMany
     */
    public function wishlist_items(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }

    public function isWishItem($id)
    {
        return $this->wishlist_items()->where('guiding_id', $id)->count() > 0;
    }

    /**
     * @return string
     */
    public function getFullNameAttribute(): string
    {
        return $this->firstname . ' ' . $this->lastname;
    }

    /**
     * The guide's gift voucher design; unknown or missing values fall back to the CaG standard.
     */
    public function voucherDesign(): VoucherDesign
    {
        return VoucherDesign::tryFrom((string) $this->voucher_design) ?? VoucherDesign::CagStandard;
    }

    /** The guide's own booking terms (Trello #1024); null = Catch A Guide standard. */
    public function bookingTerms(): HasOne
    {
        return $this->hasOne(GuideBookingTerms::class);
    }

    /** Steps of the guide's own cancellation terms, earliest first. */
    public function cancellationTiers(): HasMany
    {
        return $this->hasMany(GuideCancellationTier::class)->orderBy('position');
    }

    public function ifuserisblocked($day)
    {
        $day = date('Y-m-d H:i:s', strtotime($day));
        $blockings = BlockedEvent::whereDate('from', '<=' , $day)->whereDate('due', '>=' , $day)->where('user_id', $this->id)->get();

        if(count($blockings) > 0) {
            return false;
        }
        return true;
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
     * Public guide photo: stored upload when present, otherwise a listing image.
     */
    public function profilePhotoUrl(mixed $listing = null): string
    {
        return app(GuideProfilePhotoService::class)->url($this, $listing);
    }
}
