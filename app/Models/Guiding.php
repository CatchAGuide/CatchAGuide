<?php

namespace App\Models;

use App\Enums\TourExtraUnit;
use App\Services\Checkout\BlockedDateRanges;
use Akuechler\Geoly;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache as CacheFacade; // App\Models\Cache is a model in this namespace
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Traits\MethodTraits;
use App\Traits\ModelImageTrait;
use App\Traits\Cacheable;
use App\Traits\ScopesPubliclyVisibleGuidings;
use App\Services\Guiding\GuidingMasterDataLookup;

use App\Models\GuidingInclussion;
use App\Models\GuidingExtras;
use App\Models\Levels;
use App\Models\FishingFrom;
use App\Models\FishingType;
use App\Models\EquipmentStatus;
use App\Models\Rating;
use App\Models\GuidingRequirements;
use App\Models\GuidingAdditionalInformation;
use App\Models\GuidingRecommendations;
use App\Models\GuidingBoatType;
use App\Models\GuidingBoatDescription;
use App\Models\GuidingBoatExtras;
use App\Models\BoatExtras;
use App\Models\Language;
use App\Services\Location\GeospatialSearchService;

/**
 * @property string|null $target_fish
 * @property string|null $water_types
 * // ... add other dynamic properties as needed
 */
class Guiding extends Model
{
    use HasFactory, Geoly, ModelImageTrait, Cacheable, ScopesPubliclyVisibleGuidings;

    protected $fillable = [
        'title',
        'slug',
        'location',
        'country',
        'country_iso',
        'language',
        'water',
        'water_sonstiges',
        'targets',
        'target_fish_sonstiges',
        'methods',
        'methods_sonstiges',
        'recommended_for_anfaenger',
        'recommended_for_fortgeschrittene',
        'recommended_for_profis',
        'max_guests',
        'duration',
        'required_special_license',
        'fishing_type',
        'fishing_from',
        'description',
        'required_equipment',
        'provided_equipment',
        'additional_information',
        'price',
        'price_two_persons',
        'price_three_persons',
        'price_four_persons',
        'price_five_persons',
        'lat',
        'lng',
        'location',
        'thumbnail_id',
        'user_id',
        'fishing_from_id',
        'fishing_type_id',
        'equipment_status_id',
        'boat_information',
        'rest_method',
        'water_name',
        'catering',
        'thumbnail_path',
        'galleries',
        'needed_equipment',
        'meeting_point',
        'payment_point',
        'is_boat',
        'boat_type',
        'boat_extras',
        'target_fish',
        'fishing_methods',
        'water_types',
        'experience_level',
        'inclusions',
        'requirements',
        'recommendations',
        'other_information',
        'style_of_fishing',
        'tour_type',
        'duration_type',
        'price_type',
        'prices',
        'pricing_extra',
        'months',
        'weekdays',
        'seasonal_trip',
        'weekday_availability',
        'allowed_booking_advance',
        'booking_window',
        'gallery_images',
        'city',
        'region',
        'desc_course_of_action',
        'desc_meeting_point',
        'desc_starting_time',
        'desc_departure_time',
        'desc_tour_unique',
        'voucher_enabled',
    ];

    public const LATITUDE  = 'lat';
    public const LONGITUDE = 'lng';

    protected $columns = [
        'price',
        'price_two_persons',
        'price_three_persons',
        'price_four_persons',
        'price_five_persons',
    ];

    public $translated = null;

    /**
     * Whether guests can buy this tour as a gift voucher (on by default; the guide can switch
     * it off per tour). Callers still check that the tour itself is publicly visible.
     */
    public function acceptsVouchers(): bool
    {
        return (bool) ($this->voucher_enabled ?? true);
    }

    /**
     * List fields whose translation is a set of id-keyed rows (checkbox
     * selections / priced extras), not free text — id (+ name for the
     * checkbox fields) identifies the row, only "value"/"name" is ever
     * translated. A translation run rarely covers every id at once (see
     * GuidingTranslationService::getTranslatableFields, and admin edits made
     * one row at a time via the details modal), so the translated side is
     * usually a partial list. Returning it as-is would silently drop every
     * id that hasn't been translated yet instead of showing the
     * main-language row for it.
     */
    private const TRANSLATABLE_LIST_FIELDS = ['requirements', 'recommendations', 'other_information', 'pricing_extra'];

    public function __get($key)
    {
        if ($this->translated !== null && isset($this->translated[$key])) {
            return $this->mergeTranslatedListField($key, $this->translated[$key]);
        }
        // When translationForCurrentLocale is eager-loaded, use its json_data for translated attributes
        if ($this->relationLoaded('translationForCurrentLocale')) {
            $translation = $this->getRelation('translationForCurrentLocale');
            $sourceLanguage = $this->attributes['language'] ?? null;
            if ($translation && $sourceLanguage !== app()->getLocale()) {
                $data = $translation->json_data ?? null;
                if (is_array($data) && array_key_exists($key, $data)) {
                    return $this->mergeTranslatedListField($key, $data[$key]);
                }
            }
        }
        return parent::__get($key);
    }

    /**
     * For a TRANSLATABLE_LIST_FIELDS key, merge the translated rows over the
     * main-language rows by id — a translated row wins for its id, any id
     * missing from the translation falls back to the main-language row.
     * Non-list keys (and non-array translated values) pass through untouched.
     */
    private function mergeTranslatedListField(string $key, $translatedValue)
    {
        if (! in_array($key, self::TRANSLATABLE_LIST_FIELDS, true) || ! is_array($translatedValue)) {
            return $translatedValue;
        }

        $mainList = parent::__get($key);
        if ($mainList instanceof Collection) {
            $mainList = $mainList->values()->all();
        } elseif (! is_array($mainList)) {
            $mainList = [];
        }

        if (empty($mainList)) {
            return $translatedValue;
        }

        $translatedById = [];
        foreach (self::translatedListRows($translatedValue) as $item) {
            $translatedById[(string) $item['id']] = $item;
        }

        return array_map(function ($mainItem) use ($translatedById) {
            if (! is_array($mainItem) || ! isset($mainItem['id'])) {
                return $mainItem;
            }

            $translatedItem = $translatedById[(string) $mainItem['id']] ?? null;

            // array_merge (not a straight replace) so a translated row that only
            // carries id/value — e.g. the requirements/recommendations/other_information
            // reconstruction, which never stores `name` — doesn't drop the display
            // name that only the main-language row has.
            return $translatedItem !== null ? array_merge($mainItem, $translatedItem) : $mainItem;
        }, $mainList);
    }

    /**
     * Normalize a translated TRANSLATABLE_LIST_FIELDS value into rows that carry their own id.
     * Auto-translation (GuidingTranslationService::reconstructJsonFields) keeps the source
     * column's legacy id-keyed dict shape ({"3": "text"}), while the admin details editor
     * stores rows ([{"id":3,"value":"text"}]) — see keyListFieldById() for the same two shapes
     * on the main column. Rows without an id or text are dropped.
     *
     * @return list<array<string, mixed>>
     */
    public static function translatedListRows($value): array
    {
        $rows = [];
        foreach (decode_if_json($value, true) ?: [] as $key => $item) {
            if (is_array($item) && isset($item['id'])) {
                $rows[] = $item;
            } elseif (is_string($item) && trim($item) !== '') {
                $rows[] = ['id' => $key, 'value' => $item];
            }
        }

        return $rows;
    }

    /**
     * Translation for the current app locale (from Language table).
     * Eager load with translationForCurrentLocale to get translated attributes without extra per-model queries.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function translationForCurrentLocale(): HasOne
    {
        return $this->hasOne(Language::class, 'source_id', 'id')
            ->where('type', 'guidings')
            ->where('language', app()->getLocale());
    }

    /**
     * @return BelongsTo
     */
    public function thumbnail(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'thumbnail_id');
    }

    /**
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany
     */
    public function gallery_media(): HasMany
    {
        return $this->hasMany(GuidingGalleryMedia::class);
    }

    /**
     * @return HasMany
     */
    public function water_types(): HasMany
    {
        return $this->hasMany(GuidingWaterType::class);
    }

    /**
     * @return HasMany
     */
    public function target_fish(): HasMany
    {
        return $this->hasMany(GuidingTargetFish::class);
    }

    /**
     * @return HasMany
     */
    public function methods(): HasMany
    {
        return $this->hasMany(GuidingMethod::class);
    }


    public function fishingFrom()
    {
        return $this->belongsTo(FishingFrom::class,'fishing_from_id','id');
    }

    /**
     * Guest-facing Shore/Boat label. Never use tour_type (private/shared).
     */
    public function shoreOrBoatLabel(): string
    {
        $fromName = trim((string) ($this->fishingFrom?->name ?? ''));
        if ($fromName !== '' && ! self::looksLikeTourPrivacy($fromName)) {
            return $fromName;
        }

        if ((int) $this->is_boat === 1 || (int) $this->fishing_from_id === 1) {
            return __('guidings.boat');
        }

        return __('guidings.shore');
    }

    public static function looksLikeTourPrivacy(string $value): bool
    {
        $normalized = mb_strtolower(trim($value));

        return in_array($normalized, [
            'private',
            'shared',
            'privat',
            'geteilt',
            'private tours only',
            'shared tours possible',
            'nur private touren',
            'geteilte touren möglich',
        ], true);
    }

    public function guidingTargets()
    {
        return $this->belongsToMany(Target::class,'guiding_targets')->withTimestamps();
    }

    public function guidingMethods()
    {
        return $this->belongsToMany(Method::class,'guiding_method')->withTimestamps();
    }

    public function guidingWaters()
    {
        return $this->belongsToMany(Water::class,'guiding_waters')->withTimestamps();
    }

    public function fishingTypes()
    {
        return $this->belongsTo(FishingType::class,'fishing_type_id','id');
    }

    public function equipmentStatus(){
        return $this->belongsTo(EquipmentStatus::class,'equipment_status_id','id');
    }


    public function inclussions()
    {
        return $this->belongsToMany(Inclussion::class,'guiding_inclussions')->withTimestamps();
    }

    public function levels()
    {
        return $this->belongsToMany(Levels::class,'guiding_levels')->withTimestamps();
    }

    public function extras()
    {
        return $this->hasMany(GuidingExtras::class,'guiding_id','id');
    }

    /**
     * Translation records from languages table (type = guidings, source_id = guiding.id).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function languageTranslations(): HasMany
    {
        return $this->hasMany(Language::class, 'source_id', 'id')->where('type', 'guidings');
    }

    /**
     * @return HasMany
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function getGuideSalary(int $guests): float
    {
        $price = $this->price;
        if($guests == 2){
            $price = $this->price_two_persons;
        }
        if($guests == 3){
            $price = $this->price_three_persons;
        }
        if($guests == 4){
            $price = $this->price_four_persons;
        }
        if($guests == 5){
            $price = $this->price_five_persons;
        }
        return $price;
    }


    public function threeTargets()
    {
        $string = "";
        if($this->targets) {
            $targets = unserialize($this->targets);
            foreach($targets as $target) {
                $string .= ucfirst($target) . ", ";
            }
        }
        if($this->target_fish_sonstiges){
            $string .= ucfirst($this->target_fish_sonstiges). ", ";
        }

        return $this->removeLastComma($string);
    }

    public function threeWaters()
    {
        $string = "";
        if($this->water) {
            $waters = unserialize($this->water);
            foreach($waters as $water) {
                $string .= $water . ", ";
            }
        }

        if($this->water_sonstiges){
            $string .= ucfirst($this->water_sonstiges). ", ";
        }

        return $this->removeLastComma($string);
    }

    public function threeMethods()
    {

        $string = "";

        if($this->methods) {
            $methods = unserialize($this->methods);

            foreach($methods as $method) {
                $chk = Method::where('name',$method)->first();

                if($chk){
                    if(app()->getLocale() == "en"){
                        $method = $chk->name_en ? $chk->name_en : $chk->name ;
                    }else{
                        $method = $chk->name;
                    }
                }

                $string .= $method . ", ";
            }
        }

        if($this->methods_sonstiges){
            $string .= ucfirst($this->methods_sonstiges). ", ";
        }



        $string = $this->removeLastComma($string);






        return $string;
    }

    public function aboutme()
    {
        $aboutme = [];
        array_push($aboutme, substr($this->user->information['about_me'], 0, 350));
        array_push($aboutme, substr($this->user->information['about_me'], 350));
        return $aboutme;
    }



/*
    public function advancePayment($price)
    {
        $price = $price - 12;
        if($price > 0 && $price <= 350) {
            $advancePayment = ($price * 0.10) + 12;
        } elseif ($price > 350 && $price <= 1500) {
            $advancePayment = ($price * 0.075) + 12;
        } elseif($price > 1500) {
            $advancePayment = ($price * 0.03) + 12;
        }
        return floatval(two($advancePayment));
    }
    public function advancePaymentString($price)
    {
        $price = $price - 12;
        if($price > 0 && $price <= 350) {
            $advancePayment = ($price * 0.10) + 12;
        } elseif ($price > 350 && $price <= 1500) {
            $advancePayment = ($price * 0.075) + 12;
        } elseif($price > 1500) {
            $advancePayment = ($price * 0.03) + 12;
        }
        return $advancePayment;
    }
*/
    protected function removeLastComma (string $string):string
    {
        $return = substr($string, 0, -2);
        return $return;
    }

    public function galleries()
    {
        return $this->hasMany(Gallery::class);
    }

    public function getExcerptAttribute(){

        $description = (strip_tags(html_entity_decode($this->description,ENT_QUOTES)));
        $excerpt = Str::limit($description, 200);
        return $excerpt;
    }

    public function getColumnsWithValueCountAttribute()
    {
        $count = 0;

        foreach ($this->columns as $column) {
            $value = $this->$column;

            if (!is_null($value) && $value >= 0) {
                $count++;
            }
        }

        return $count;
    }

    public function scopeFilterByRequestValue($query, $requestValue)
    {
        if ($requestValue) {
            $query->whereHas('columnsWithValueCount', function ($query) use ($requestValue) {
                $query->where('columns_with_value_count', $requestValue);
            });
        }

        return $query;
    }

    public function getGuidingPriceByPerson($person)
    {
        if ($this->price_type == 'per_person') {
            $prices = decode_if_json($this->prices, true);
            foreach($prices as $price){
                if($price['person'] == $person){
                    return $price['amount'];
                }
            }
        } else {
            return $this->price / $person;
        }
    }

    /**
     * Resolve a listing/booking style total for a guest count.
     *
     * For per-person tiers, `amount` is the tour total for that person count.
     * For fixed/per-boat pricing, `price` is the tour total regardless of guests.
     *
     * @return array{total: int, per_person: int, guests: int, is_fixed: bool}|null
     */
    public function resolvePriceForGuests(int $guests): ?array
    {
        $guests = max(1, $guests);

        if ($this->price_type === 'per_person') {
            $prices = collect(decode_if_json($this->prices, true) ?: [])
                ->filter(fn ($price) => is_array($price)
                    && isset($price['person'], $price['amount'])
                    && (int) $price['person'] > 0
                    && (float) $price['amount'] > 0)
                ->map(fn (array $price) => [
                    'person' => (int) $price['person'],
                    'amount' => (float) $price['amount'],
                ])
                ->sortBy('person')
                ->values();

            if ($prices->isEmpty()) {
                return null;
            }

            $entry = $prices->firstWhere('person', $guests)
                ?? $prices->first(fn (array $price) => $price['person'] >= $guests)
                ?? $prices->last();

            $personCount = max(1, (int) $entry['person']);
            $total = (int) round((float) $entry['amount']);

            return [
                'total' => $total,
                'per_person' => (int) round($total / $personCount),
                'guests' => $personCount,
                'is_fixed' => false,
            ];
        }

        $total = (float) $this->price;
        if ($total <= 0) {
            return null;
        }

        $roundedTotal = (int) round($total);

        return [
            'total' => $roundedTotal,
            'per_person' => (int) round($roundedTotal / $guests),
            'guests' => $guests,
            'is_fixed' => true,
        ];
    }

    /**
     * Price used to sort listings by price: the amount the listing card shows for this guest count
     * (see TourCardPresenter::listingPriceFields), so price sorting follows the visible prices.
     * Falls back to the card's "from" per-person price when no total resolves.
     */
    public function listingSortPrice(int $guests): ?int
    {
        $price = $this->resolvePriceForGuests($guests)['total'] ?? $this->getLowestPrice();

        return $price > 0 ? $price : null;
    }

    /**
     * Guest count to pre-select on the product booking widget.
     * Clamps to min/max guests and, for per-person tiers, the nearest priced option.
     */
    public function resolveBookingGuestCount(?int $requestedGuests): ?int
    {
        if ($requestedGuests === null || $requestedGuests < 1) {
            return null;
        }

        $max = (int) ($this->max_guests ?: 0);
        $min = max(1, (int) ($this->min_guests ?: 1));
        $guests = $requestedGuests;

        if ($max > 0) {
            $guests = min($max, $guests);
        }
        $guests = max($min, $guests);

        if ($this->price_type === 'per_person') {
            $resolved = $this->resolvePriceForGuests($guests);
            if ($resolved === null) {
                return null;
            }

            $tier = (int) $resolved['guests'];
            if ($max > 0) {
                $tier = min($max, $tier);
            }

            return max($min, $tier);
        }

        return $guests;
    }

    /**
     * Person/price pairs for the product booking stepper.
     *
     * @return list<array{person: int, amount: float}>
     */
    public function bookingGuestOptions(): array
    {
        if ($this->price_type === 'per_person') {
            return collect(decode_if_json($this->prices) ?: [])
                ->filter(fn ($price) => is_array($price)
                    && isset($price['person'], $price['amount'])
                    && (int) $price['person'] > 0
                    && (float) $price['amount'] > 0)
                ->map(fn (array $price) => [
                    'person' => (int) $price['person'],
                    'amount' => (float) $price['amount'],
                ])
                ->sortBy('person')
                ->values()
                ->all();
        }

        $max = max(1, (int) $this->max_guests);
        $min = max(1, (int) ($this->min_guests ?: 1));
        if ($min > $max) {
            $min = $max;
        }

        $amount = (float) $this->price;
        $options = [];
        for ($i = $min; $i <= $max; $i++) {
            $options[] = [
                'person' => $i,
                'amount' => $amount,
            ];
        }

        return $options;
    }

    public function defaultBookingGuestCount(?int $preselectedGuests): int
    {
        $options = $this->bookingGuestOptions();
        $fallback = (int) ($options[0]['person'] ?? 1);
        $requested = $preselectedGuests ?? $fallback;

        return $this->resolveBookingGuestCount($requested) ?? $fallback;
    }

    public function ratings(){
        return $this->hasMany(Rating::class,'guide_id','id');
    }

    public function reviews(){
        return $this->hasMany(Review::class,'guiding_id','id');
    }

    public function boatType(){
        return $this->hasOne(GuidingBoatType::class,'id','boat_type');
    }

    public function getLowestPrice(): int
    {
        if ($this->price_type === 'per_person') {
            $prices = decode_if_json($this->prices, true);
            if (! is_array($prices) || empty($prices)) {
                return 0;
            }

            $perPersonPrices = collect($prices)
                ->filter(fn ($price) => is_array($price) && isset($price['amount']) && (float) $price['amount'] > 0)
                ->map(function ($price) {
                    $personCount = max(1, (int) ($price['person'] ?? 1));

                    return (int) round((float) $price['amount'] / $personCount);
                })
                ->filter(fn ($price) => $price > 0)
                ->all();

            return ! empty($perPersonPrices) ? (int) min($perPersonPrices) : 0;
        }

        $maxGuests = max(1, (int) $this->max_guests);

        return (int) round((float) $this->price / $maxGuests);
    }

    /**
     * Days guests can't book this tour on, as [from, due] ranges. The guide's per-date openings
     * (Guide Area › Calendar, tour_date_openings) lift the tour's season/weekday rules and the
     * guide's manual blocks for that date; bookings, requests, private-calendar busy days and the
     * booking window / advance notice stay (see blockedEventSources()).
     */
    public function getBlockedEvents(?int $excludeCalendarScheduleId = null)
    {
        $sources = $this->blockedEventSources($excludeCalendarScheduleId);

        return array_merge($sources['fixed'], BlockedDateRanges::withoutDates($sources['overridable'], $this->openedDates()));
    }

    /** Dates from today on that the guide opened this tour on (TourDateOpening). @return list<string> */
    public function openedDates(): array
    {
        return TourDateOpening::query()
            ->where('guiding_id', $this->id)
            ->whereDate('date', '>=', now()->toDateString())
            ->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();
    }

    /**
     * The blocked events split by whether a per-date opening may lift them:
     * - overridable: the tour's season/weekday rules (tour_schedule rows and the derived ranges)
     *   and the guide's manual blocks (custom/vacation schedules not imported from iCal);
     * - fixed: bookings and requests, private-calendar (iCal) busy days, booking window, advance notice.
     *
     * @return array{fixed: list<array<string, mixed>>, overridable: list<array<string, mixed>>}
     */
    public function blockedEventSources(?int $excludeCalendarScheduleId = null): array
    {
        // IMPORTANT:
        // CalendarSchedule rows are shared across multiple guidings of the same guide user.
        // For the guiding PDP we must only lock:
        // - this guiding's own `tour_schedule` rows (availability-based blocks)
        // - dates that belong to bookings of THIS guiding
        // - guide-level blocks like vacation/custom schedules
        //
        // Guide Area spec (2.10, "one tour per guide per day"):
        // - an open request or a confirmed booking on ANY of the guide's tours locks the day here too;
        // - this tour's declined requests keep the day locked (the guide was asked and said no);
        // - cancelled bookings and expired requests (stored as cancelled) release the day.
        $bookingBlockedEventIds = Booking::query()
            ->whereNotNull('blocked_event_id')
            ->whereIn('guiding_id', Guiding::query()->select('id')->where('user_id', $this->user_id))
            ->where(function ($q) {
                $q->where('status', 'accepted')
                    ->orWhere(fn ($p) => $p->where('status', 'pending')->where(fn ($e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now())))
                    ->orWhere(fn ($own) => $own->where('guiding_id', $this->id)->where('status', 'rejected'));
            })
            ->pluck('blocked_event_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $bookingBlockedEventIdsInt = array_map('intval', $bookingBlockedEventIds);

        // PERF:
        // Don't load all $this->user->calendar_schedules (could be large).
        // Fetch only rows relevant for this PDP calendar.
        $scheduleQuery = CalendarSchedule::query()
            ->select(['id', 'date', 'type', 'source', 'guiding_id', 'user_id'])
            ->where('user_id', $this->user_id)
            ->where(function ($q) use ($bookingBlockedEventIdsInt) {
                $q->whereIn('type', ['vacation_schedule', 'vacation_request']);

                // Guide blocks: without a tour they close the whole day; with one, only that tour
                // ("blocking a single tour leaves the other tours bookable", Guide Area spec 7).
                $q->orWhere(function ($custom) {
                    $custom->where('type', 'custom_schedule')
                        ->where(fn ($g) => $g->whereNull('guiding_id')->orWhere('guiding_id', $this->id));
                });

                $q->orWhere(function ($q2) {
                    $q2->where('type', 'tour_schedule')
                        ->where('guiding_id', $this->id);
                });

                if (!empty($bookingBlockedEventIdsInt)) {
                    $q->orWhere(function ($q3) use ($bookingBlockedEventIdsInt) {
                        $q3->where('type', 'tour_request')
                            ->whereIn('id', $bookingBlockedEventIdsInt);
                    });
                }
            });

        $fixed = [];
        $overridable = [];
        foreach ($scheduleQuery->get() as $blocked) {
            $day = date('Y-m-d', strtotime($blocked->date));
            $event = ['from' => $day, 'due' => $day, 'id' => $blocked->id];

            // A per-date opening lifts the tour's rules and the guide's own blocks, never a booking,
            // a request or a busy day from the guide's private calendar.
            $liftable = in_array($blocked->type, ['tour_schedule', 'vacation_schedule'], true)
                || ($blocked->type === 'custom_schedule' && $blocked->source !== CalendarSchedule::SOURCE_ICAL);

            if ($liftable) {
                $overridable[] = $event;
            } else {
                $fixed[] = $event;
            }
        }

        // Safety net:
        // The PDP calendar must always reflect *this guiding's* weekday/month availability even if
        // calendar_schedule generation is missing/outdated. We therefore derive additional blocked
        // ranges directly from the guiding settings and merge them in.
        foreach ($this->getAvailabilityDerivedBlockedRanges(12) as $range) {
            $overridable[] = $range;
        }

        $today = now();

        // Add booking window restrictions
        if ($this->booking_window !== 'no_limitation') {
            $bookingWindowMonths = [
                'six_months' => 6,
                'nine_months' => 9,
                'twelve_months' => 12
            ];

            if (isset($bookingWindowMonths[$this->booking_window])) {
                $blockFrom = $today->copy()->addMonths($bookingWindowMonths[$this->booking_window])->addDay();

                $fixed[] = [
                    "from" => $blockFrom->format('Y-m-d'),
                    "due" => $blockFrom->copy()->addYears(10)->format('Y-m-d')
                ];
            }
        }

        // Add advance booking restrictions
        $advanceBookingPeriods = [
            'same_day' => fn($date) => $date->endOfDay(),
            'three_days' => fn($date) => $date->addDays(3),
            'one_week' => fn($date) => $date->addWeek(),
            'one_month' => fn($date) => $date->addMonth()
        ];

        if (isset($advanceBookingPeriods[$this->allowed_booking_advance])) {
            $blockUntil = $advanceBookingPeriods[$this->allowed_booking_advance]($today->copy());

            $fixed[] = [
                "from" => $today->format('Y-m-d'),
                "due" => $blockUntil->format('Y-m-d')
            ];
        }

        if ($excludeCalendarScheduleId !== null) {
            $keep = fn (array $range) => (int) ($range['id'] ?? 0) !== $excludeCalendarScheduleId;
            $fixed = array_values(array_filter($fixed, $keep));
            $overridable = array_values(array_filter($overridable, $keep));
        }

        return ['fixed' => $fixed, 'overridable' => $overridable];
    }

    public function isDateBlocked(string $date, ?int $excludeCalendarScheduleId = null): bool
    {
        $day = Carbon::parse($date)->toDateString();

        foreach ($this->getBlockedEvents($excludeCalendarScheduleId) as $range) {
            if ($day >= $range['from'] && $day <= $range['due']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Derive blocked date ranges from this guiding's month/weekday availability.
     * This enforces per-guiding availability on the PDP even if calendar_schedule rows
     * are missing or stale.
     *
     * @param int $monthsAhead
     * @return array<int, array{from:string,due:string}>
     */
    private function getAvailabilityDerivedBlockedRanges(int $monthsAhead = 12): array
    {
        $availableMonths = decode_if_json($this->months, true) ?? [];
        $availableWeekdays = decode_if_json($this->weekdays, true) ?? [];

        // Normalize: if not configured, treat as "all allowed"
        $availableMonths = array_values(array_filter(array_map('strtolower', (array) $availableMonths)));
        $availableWeekdays = array_values(array_filter(array_map('strtolower', (array) $availableWeekdays)));

        if (empty($availableMonths)) {
            $availableMonths = ['january','february','march','april','may','june','july','august','september','october','november','december'];
        }
        if (empty($availableWeekdays)) {
            $availableWeekdays = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'];
        }

        $start = Carbon::today();
        $end = Carbon::today()->addMonths($monthsAhead);

        $blockedDates = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $month = strtolower($d->format('F'));
            $weekday = strtolower($d->format('l'));

            $monthAvailable = in_array($month, $availableMonths, true);
            $weekdayAvailable = in_array($weekday, $availableWeekdays, true);

            if (!$monthAvailable || !$weekdayAvailable) {
                $blockedDates[] = $d->format('Y-m-d');
            }
        }

        if (empty($blockedDates)) {
            return [];
        }

        // Compress consecutive blocked dates into ranges to keep payload small.
        sort($blockedDates);
        $ranges = [];
        $rangeStart = $blockedDates[0];
        $prev = $blockedDates[0];

        for ($i = 1; $i < count($blockedDates); $i++) {
            $cur = $blockedDates[$i];
            $prevDate = Carbon::createFromFormat('Y-m-d', $prev);
            $expected = $prevDate->copy()->addDay()->format('Y-m-d');

            if ($cur !== $expected) {
                $ranges[] = ['from' => $rangeStart, 'due' => $prev];
                $rangeStart = $cur;
            }
            $prev = $cur;
        }
        $ranges[] = ['from' => $rangeStart, 'due' => $prev];

        return $ranges;
    }

    /**
     * Filter guidings based on location and radius
     * 
     * @param string $location City or country name
     * @param int|null $radius Search radius in kilometers
     * @return \Illuminate\Database\Eloquent\Collection
     */
    /**
     * @param  array<string, mixed>  $geoParams  bounds_*, place_types, country_short, place_id
     */
    public static function locationFilter(
        $city = null,
        $country = null,
        $region = null,
        ?int $radius = null,
        $placeLat = null,
        $placeLng = null,
        array $geoParams = []
    ) {
        $cacheKey = 'location_filter_' . md5(serialize([
            $city, $country, $region, $radius, $placeLat, $placeLng, $geoParams,
        ]));

        $ttl = (int) config('location_search.cache_ttl_seconds', 3600);
        $cachedResult = CacheFacade::get($cacheKey);
        if ($cachedResult) {
            return $cachedResult;
        }

        $locationLabel = implode(', ', array_filter([$city, $region, $country], fn ($v) => ! empty($v)));

        $searchParams = array_merge([
            'city' => $city,
            'country' => $country,
            'region' => $region,
            'radius' => $radius,
            'placeLat' => $placeLat,
            'placeLng' => $placeLng,
        ], $geoParams);

        $geoService = app(GeospatialSearchService::class);
        $geoResult = $geoService->search($searchParams);

        $messageLevel = $geoResult['message_level'];
        $messageKey = match ($messageLevel) {
            1 => 'search-request.searchLevel1',
            2 => 'search-request.searchLevel2',
            default => 'search-request.searchLevel3',
        };

        $returnData = [
            'message' => str_replace('#location#', $locationLabel, __($messageKey)),
            'ids' => $geoResult['ids']->values()->all(),
            'scope' => $geoResult['scope'],
            'area_type' => $geoResult['area_type'],
        ];

        CacheFacade::put($cacheKey, $returnData, $ttl);

        return $returnData;
    }

    /**
     * Parse location string into components
     * 
     * @param string $location
     * @return array
     */
    private static function parseLocation(string $location): array
    {
        // Initialize return array
        $result = [
            'original' => $location,
            'city' => null,
            'country' => null
        ];

        // Remove any extra whitespace and split by comma
        $parts = array_map('trim', explode(',', $location));

        if (count($parts) === 1) {
            // Single location provided - need to determine if it's a city or country
            $geocodeResult = getCoordinatesFromLocation($location);
            if ($geocodeResult) {
                $result['city'] = $geocodeResult['city'];
                $result['country'] = $geocodeResult['country'];
            }
        } else {
            // City and country provided
            $result['city'] = $parts[0];
            $result['country'] = $parts[1];
        }

        return $result;
    }

    /**
     * Get coordinates from location using Google Geocoding API
     */
    private static function getCoordinatesFromLocation(string $location): ?array
    {
        $geocodeResult = getCoordinatesFromLocation($location, true);
        if (!$geocodeResult) {
            return null;
        }

        return [
            'lat' => $geocodeResult['lat'],
            'lng' => $geocodeResult['lng'],
            'type' => $geocodeResult['types']
        ];
    }

    /**
     * Get localized fishing method names
     * @return array
     */
    public function getFishingMethodNames($methodsMap = null): array
    {
        $methodIds = decode_if_json($this->fishing_methods) ?? [];
        if (empty($methodIds)) {
            return [];
        }
        return collect($methodIds)->map(function($item) use ($methodsMap) {
            if (is_numeric($item)) {
                if ($methodsMap && $methodsMap->has($item)) {
                    $method = $methodsMap[$item];
                } else {
                    $method = app(GuidingMasterDataLookup::class)->find(Method::class, $item);
                }
                if ($method && $method->name) {
                    return [
                        'id' => $method->id,
                        'name' => $method->name
                    ];
                }
            }
            if ($item) {
                return [
                    'id' => null,
                    'name' => $item
                ];
            }
            return null;
        })->filter()->toArray();
    }

    /**
     * Get localized target fish names
     * @return array
     */
    public function getTargetFishNames($targetsMap = null): array
    {
        $targetIds = decode_if_json($this->target_fish) ?? [];
        if (empty($targetIds)) {
            return [];
        }
        return collect($targetIds)->map(function($item) use ($targetsMap) {
            if (is_numeric($item)) {
                if ($targetsMap && $targetsMap->has($item)) {
                    $target = $targetsMap[$item];
                } else {
                    $target = app(GuidingMasterDataLookup::class)->find(Target::class, $item);
                }
                if ($target && $target->name) {
                    return [
                        'id' => $target->id,
                        'name' => $target->name
                    ];
                }
            }
            if ($item) {
                return [
                    'id' => null,
                    'name' => $item
                ];
            }
            return null;
        })->filter()->toArray();
    }

    /**
     * Get localized inclusion names
     * @return array
     */
    public function getInclusionNames($inclussionsMap = null): array
    {
        $inclusionIds = decode_if_json($this->inclusions) ?? [];
        if (empty($inclusionIds)) {
            return [];
        }
        return collect($inclusionIds)->map(function($item) use ($inclussionsMap) {
            if (is_numeric($item)) {
                if ($inclussionsMap && $inclussionsMap->has($item)) {
                    $inclusion = $inclussionsMap[$item];
                } else {
                    $inclusion = app(GuidingMasterDataLookup::class)->find(Inclussion::class, $item);
                }
                if ($inclusion && $inclusion->name) {
                    return [
                        'id' => $inclusion->id,
                        'name' => $inclusion->name
                    ];
                }
            }
            if ($item) {
                return [
                    'id' => null,
                    'name' => $item
                ];
            }
            return null;
        })->filter()->toArray();
    }

    /**
     * Get localized water names
     * @return array
     */
    public function getWaterNames($watersMap = null): array
    {
        $waterIds = decode_if_json($this->getAttribute('water_types')) ?? [];
        if (empty($waterIds)) {
            return [];
        }
        return collect($waterIds)->map(function($item) use ($watersMap) {
            if (is_numeric($item)) {
                $waterId = (int) $item;
                if ($watersMap && $watersMap->has($waterId)) {
                    $water = $watersMap[$waterId];
                } else {
                    $water = app(GuidingMasterDataLookup::class)->find(Water::class, $waterId);
                }
                if ($water && $water->name) {
                    $attributes = $water->getAttributes();

                    return [
                        'id' => $water->id,
                        'name' => $water->name,
                        'name_en' => $attributes['name_en'] ?? null,
                    ];
                }
            }
            if ($item) {
                return [
                    'id' => null,
                    'name' => $item
                ];
            }
            return null;
        })->filter()->toArray();
    }

    public function getBoatExtras(): array
    {
        $boatExtras = decode_if_json($this->boat_extras) ?? [];
        
        if (empty($boatExtras)) {
            return [];
        }

        return collect($boatExtras)->map(function($item) {
            if (is_numeric($item)) {
                $extra = app(GuidingMasterDataLookup::class)->find(BoatExtras::class, $item);
                if ($extra && $extra->name) {
                    return [
                        'id' => $extra->id,
                        'name' => $extra->name
                    ];
                }
                return null;
            }
            
            if ($item) {
                return [
                    'id' => null,
                    'name' => $item
                ];
            }
            return null;
        })->filter()->toArray();
    }

    /**
     * Normalize a TRANSLATABLE_LIST_FIELDS raw column value into an id-keyed
     * collection. Storage has used two shapes over time: an id-keyed dict
     * (legacy save path, e.g. {"3": "text"}) and a list of rows that carry
     * their own `id` (current save path, e.g. [{"id":3,"value":"text"}]) —
     * keying by the raw array's own list index (the previous behavior)
     * silently paired each row with the wrong GuidingRequirements /
     * GuidingRecommendations / GuidingAdditionalInformation record.
     */
    private function keyListFieldById($rawValue)
    {
        return collect(decode_if_json($rawValue, true))->mapWithKeys(function ($item, $key) {
            $id = is_array($item) && isset($item['id']) ? $item['id'] : $key;
            return [$id => $item];
        });
    }

    /**
     * Get the requirements associated with the guiding.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getRequirementsAttribute()
    {
        if (!$this->attributes['requirements']) {
            return collect();
        }

        $requirementsData = $this->keyListFieldById($this->attributes['requirements']);
        return GuidingRequirements::whereIn('id', $requirementsData->keys())
            ->get()
            ->map(function ($requirement) use ($requirementsData) {
                $data = $requirementsData[$requirement->id];

                $value = is_array($data) && isset($data['value']) ? $data['value'] : $data;

                return [
                    'id' => $requirement->id,
                    'value' => $value,
                    'source_value' => $value,
                    'name' => $requirement->name,
                ];
            });
    }

    public function getOtherInformationAttribute()
    {
        if (!$this->attributes['other_information']) {
            return collect();
        }

        $otherInformationData = $this->keyListFieldById($this->attributes['other_information']);

        return GuidingAdditionalInformation::whereIn('id', $otherInformationData->keys())
            ->get()
            ->map(function ($otherInformation) use ($otherInformationData) {
                $data = $otherInformationData[$otherInformation->id];
                $value = is_array($data) && isset($data['value']) ? $data['value'] : $data;

                return [
                    'id' => $otherInformation->id,
                    'value' => $value,
                    'source_value' => $value,
                    'name' => $otherInformation->name,
                ];
            });
    }

    public function getRecommendationsAttribute()
    {
        if (!$this->attributes['recommendations']) {
            return collect();
        }

        $recommendationsData = $this->keyListFieldById($this->attributes['recommendations']);

        return GuidingRecommendations::whereIn('id', $recommendationsData->keys())
            ->get()
            ->map(function ($recommendation) use ($recommendationsData) {
                $data = $recommendationsData[$recommendation->id];
                $value = is_array($data) && isset($data['value']) ? $data['value'] : $data;

                return [
                    'id' => $recommendation->id,
                    'value' => $value,
                    'source_value' => $value,
                    'name' => $recommendation->name,
                ];
            });
    }

    public function getBoatInformationAttribute()
    {
        if (!$this->attributes['boat_information']) {
            return collect();
        }
        
        $boatInformationData = collect(decode_if_json($this->attributes['boat_information'], true));
        
        return GuidingBoatDescription::whereIn('id', array_keys($boatInformationData->all()))
            ->get()
            ->map(function ($boatInformation) use ($boatInformationData) {
                $data = $boatInformationData[$boatInformation->id];
                return [
                    'id' => $boatInformation->id,
                    'value' => isset($data['value']) ? $data['value'] : $data,
                    'name' => $boatInformation->name
                ];


            });
    }

    public function getPricingExtraAttribute()
    {
        if (!$this->attributes['pricing_extra']) {
            return collect();
        }

        $maxId = ExtrasPrice::max('id') ?? 10000; // Get highest existing ID or start at 10000
        $counter = $maxId + 1; // Start counter above highest existing ID
        
        return collect(decode_if_json($this->attributes['pricing_extra'], true))->map(function ($item) use (&$counter) {
            // Check if name is numeric (an ID)
            if (is_numeric($item['name'])) {
                // Try to find matching ExtrasPrice
                $extraPrice = ExtrasPrice::find($item['name']);
                if ($extraPrice) {
                    return [
                        'id' => $extraPrice->id,
                        'name' => $extraPrice->name,
                        'price' => $item['price'],
                        'unit' => TourExtraUnit::fromListing($item['unit'] ?? null)->value,
                    ];
                }
            }
            
            // If name is not numeric or ExtrasPrice not found, generate an ID
            $result = [
                'id' => $counter, // Use incrementing counter that's guaranteed to not overlap
                'name' => $item['name'],
                'price' => $item['price'],
                'unit' => TourExtraUnit::fromListing($item['unit'] ?? null)->value,
            ];
            $counter++;
            return $result;
        });
    }

    /**
     * Canonical public URL for this tour offer.
     */
    public function publicShowUrl(array $query = []): string
    {
        return route('guidings.show', array_merge(['slug' => $this->slug], $query));
    }

    /**
     * Helper methods for status checking
     */
    public function isPublished(): bool
    {
        return $this->status == 1;
    }

    public function isDraft(): bool
    {
        return $this->status == 2;
    }

    public function isDisabled(): bool
    {
        return $this->status == 0;
    }

    /**
     * Whether this draft tour has all the data required to go public.
     *
     * Mirrors the not-draft validation enforced in StoreNewGuidingRequest so
     * that approving a guide can safely auto-publish only the tours that
     * already meet the public-listing requirements.
     */
    public function isCompleteForPublishing(): bool
    {
        return $this->publishingGaps() === [];
    }

    /**
     * What a tour still lacks before it can go live, as stable keys (labels in
     * guide_area.tours.gaps.*). Empty when isCompleteForPublishing() is true; same rules.
     *
     * @return list<string>
     */
    public function publishingGaps(): array
    {
        $hasItems = static function ($jsonOrArray): bool {
            if (is_array($jsonOrArray)) {
                return count(array_filter($jsonOrArray, static fn ($v) => filled($v))) > 0;
            }
            if (! is_string($jsonOrArray) || $jsonOrArray === '') {
                return false;
            }
            $decoded = json_decode($jsonOrArray, true);
            return is_array($decoded)
                && count(array_filter($decoded, static fn ($v) => filled($v))) > 0;
        };

        $gallery = $this->gallery_images;
        if (is_string($gallery)) {
            $gallery = json_decode($gallery, true) ?? [];
        }

        $gaps = [
            'title' => ! filled($this->title),
            'location' => ! filled($this->location),
            'target_fish' => ! $hasItems($this->getAttribute('target_fish')),
            'fishing_methods' => ! $hasItems($this->getAttribute('fishing_methods')),
            'water_types' => ! $hasItems($this->getAttribute('water_types')),
            'fishing_type' => ! filled($this->fishing_type_id),
            'description' => collect(['desc_course_of_action', 'desc_meeting_point', 'desc_tour_unique', 'desc_starting_time'])
                ->contains(fn (string $field) => ! filled($this->{$field})),
            'tour_type' => ! filled($this->tour_type),
            'duration' => ! filled($this->duration_type) || (int) $this->duration <= 0,
            'max_guests' => (int) $this->max_guests <= 0,
            'price' => ! filled($this->price_type) || (float) $this->price <= 0,
            'booking_rules' => ! filled($this->allowed_booking_advance) || ! filled($this->booking_window),
            'season' => ! filled($this->seasonal_trip),
            'boat_type' => (int) $this->is_boat === 1 && ! filled($this->boat_type),
            'photos' => ! is_array($gallery) || count(array_filter($gallery, static fn ($v) => filled($v))) < 5,
        ];

        return array_keys(array_filter($gaps));
    }

    /**
     * Rematch thumbnail_path to a gallery entry (exact or basename) and persist when stale.
     */
    public function healThumbnailPath(): bool
    {
        $gallery = $this->gallery_images;
        if (is_string($gallery)) {
            $gallery = json_decode($gallery, true) ?? [];
        }
        if (! is_array($gallery)) {
            $gallery = [];
        }

        $aligned = align_listing_thumbnail_path($this->thumbnail_path, $gallery);
        if ($aligned === null || $aligned === '' || $aligned === $this->thumbnail_path) {
            return false;
        }

        $this->thumbnail_path = $aligned;
        $this->saveQuietly();

        return true;
    }
}
