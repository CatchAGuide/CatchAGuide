<?php

namespace App\Models;

use App\Contracts\Booking\HasStatusHistoryContract;
use App\Enums\Crm\ProductType;
use App\Traits\HasCrmStatus;
use App\Traits\HasStatusHistory;
use App\Traits\HasVacationReview;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class CampVacationBooking extends Model implements HasStatusHistoryContract
{
    use HasFactory, HasStatusHistory, HasVacationReview, HasCrmStatus {
        HasCrmStatus::statusLabel insteadof HasStatusHistory;
    }

    public const STATUS_NEW = 'new';
    public const STATUS_CLARIFYING = 'clarifying';
    public const STATUS_OFFER_SENT = 'offer_sent';
    public const STATUS_BOOKED = 'booked';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_LOST = 'lost';

    public const SOURCE_CAMP = 'camp';
    public const SOURCE_VACATION = 'vacation';

    protected $table = 'camp_vacation_bookings';

    protected $fillable = [
        'source_type',
        'source_id',
        'preferred_date',
        'nights',
        'accommodation_id',
        'rental_boat_id',
        'guiding_id',
        'special_offer_id',
        'estimated_total',
        'currency',
        'price_breakdown',
        'number_of_persons',
        'name',
        'first_name',
        'last_name',
        'email',
        'user_id',
        'language',
        'phone_country_code',
        'phone',
        'admin_comment',
        'message',
        'status',
        'review_token',
        'review_requested_at',
    ];

    protected $casts = [
        'preferred_date' => 'date',
        'number_of_persons' => 'integer',
        'nights' => 'integer',
        'estimated_total' => 'decimal:2',
        'price_breakdown' => 'array',
    ];

    public static function crmProduct(): ProductType
    {
        return ProductType::Camp;
    }

    public function camp(): BelongsTo
    {
        return $this->belongsTo(Camp::class, 'source_id');
    }

    public function accommodation(): BelongsTo
    {
        return $this->belongsTo(Accommodation::class);
    }

    public function rentalBoat(): BelongsTo
    {
        return $this->belongsTo(RentalBoat::class);
    }

    public function guiding(): BelongsTo
    {
        return $this->belongsTo(Guiding::class);
    }

    public function specialOffer(): BelongsTo
    {
        return $this->belongsTo(SpecialOffer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Language for mails to the guest: the signed-in sender's own language setting first, then
     * the language of the page the request was sent from, then the current locale.
     */
    public function customerLocale(): string
    {
        $supported = array_values(config('app.locales', []));

        foreach ([$this->user?->language, $this->language] as $candidate) {
            $locale = EmailLog::normalizeLanguage(is_string($candidate) ? $candidate : null);
            if (in_array($locale, $supported, true)) {
                return $locale;
            }
        }

        return app()->getLocale();
    }


    public static function sourceTypeLabel(string $type): string
    {
        $key = 'message.contact_request_source.' . strtolower($type);
        $label = __($key);
        return $label !== $key ? $label : ($type ?: '—');
    }

    /** @var array{0: string, 1: ?Model}|null  source loaded once per instance, keyed by type:id */
    private ?array $sourceModelCache = null;

    public function getSourceModel(): ?Model
    {
        if (empty($this->source_type) || empty($this->source_id)) {
            return null;
        }

        // The list pages call several getSource*() helpers per row: load the listing once.
        $key = strtolower($this->source_type).':'.$this->source_id;
        if ($this->sourceModelCache !== null && $this->sourceModelCache[0] === $key) {
            return $this->sourceModelCache[1];
        }

        $model = match (strtolower($this->source_type)) {
            self::SOURCE_CAMP => Camp::find($this->source_id),
            self::SOURCE_VACATION => Vacation::find($this->source_id),
            default => null,
        };
        $this->sourceModelCache = [$key, $model];

        return $model;
    }

    public function getSourceLabel(): ?string
    {
        $model = $this->getSourceModel();
        if (!$model) {
            if ($this->source_type && $this->source_id) {
                return self::sourceTypeLabel($this->source_type) . ' #' . $this->source_id;
            }
            return null;
        }

        $title = $model->title ?? $model->slug ?? ('#' . $this->source_id);
        if (is_string($title)) {
            return self::sourceTypeLabel($this->source_type) . ' #' . $this->source_id . ': ' . $title;
        }
        return self::sourceTypeLabel($this->source_type) . ' #' . $this->source_id;
    }

    public function getSourceFrontUrl(): ?string
    {
        $model = $this->getSourceModel();
        if (!$model) {
            return null;
        }

        return match (strtolower($this->source_type)) {
            self::SOURCE_CAMP => $model->slug ? route('vacations.camps.show', $model->slug) : null,
            self::SOURCE_VACATION => $model->slug ? route('vacations.camps.show', $model->slug) : null,
            default => null,
        };
    }

    public function getSourceThumbnailUrl(): ?string
    {
        $model = $this->getSourceModel();
        if (!$model || empty($model->thumbnail_path)) {
            return null;
        }
        $path = trim((string) $model->thumbnail_path);
        if ($path === '') {
            return null;
        }
        if (str_starts_with($path, 'http') || str_starts_with($path, '//')) {
            return $path;
        }
        return asset(ltrim($path, '/'));
    }

    public function getSourceLocation(): ?string
    {
        $model = $this->getSourceModel();
        if (!$model) {
            return null;
        }
        if (!empty($model->location)) {
            return (string) $model->location;
        }
        $parts = array_filter([
            $model->city ?? null,
            $model->region ?? null,
            $model->country ?? null,
        ]);
        return $parts ? implode(', ', $parts) : null;
    }

    public function getSourceTitle(): ?string
    {
        $model = $this->getSourceModel();
        if (!$model) {
            return null;
        }
        return $model->title ?? $model->slug ?? ('#' . $this->source_id);
    }

    public function financeItem(): MorphOne
    {
        return $this->morphOne(FinanceItem::class, 'billable');
    }
}

