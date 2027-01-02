<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Domain\Vacation\VacationListingFilter;
use App\Presenters\Reviews\ReviewSectionPresenter;
use App\Services\Search\ListingSearchStateService;
use App\Services\Checkout\Trip\TripCheckoutOffer;
use App\Services\Seo\ListingMetaDescriptionBuilder;
use App\Services\Seo\StructuredDataBuilder;
use App\Services\Translation\ListingTranslationService;
use App\Services\Translation\ListingViewTranslationService;
use App\Services\Trip\TripCacheService;
use App\Services\Trip\TripOfferViewMapper;
use App\Services\Vacation\VacationReviewService;
use App\Services\Vacation\VacationReviewStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;
use Throwable;

class TripOfferController extends Controller
{
    /**
     * Spots below this number are considered "almost full".
     * Example: 2 => 1 spot left is almost full; 0 is fully booked.
     */
    private int $almostFullThreshold = 2;

    public function __construct(
        private TripOfferViewMapper $mapper,
        private TripCacheService $cache,
        private ListingViewTranslationService $viewTranslation,
        private ListingSearchStateService $searchState,
        private StructuredDataBuilder $structuredData,
        private VacationReviewService $vacationReviews,
        private VacationReviewStats $vacationReviewStats,
        private ReviewSectionPresenter $reviewSections,
        private ListingMetaDescriptionBuilder $metaDescriptions,
    ) {}

    public function show(Request $request, string $slug): View
    {
        $trip = Trip::with(['availabilityDates'])
            ->where('slug', $slug)
            ->whereIn('status', ['active', 'draft'])
            ->firstOrFail();

        $isDraft = (string) $trip->status === 'draft';

        $tripView = $this->cache->rememberTripOfferViewModel(
            $slug,
            app()->getLocale(),
            function () use ($trip) {
                $tripForView = clone $trip;
                $this->viewTranslation->applyToModel($tripForView, ListingTranslationService::TYPE_TRIP);

                return $this->mapper->map($tripForView);
            }
        );

        $gallery = $this->buildGallery($trip);
        $presentation = $this->cache->rememberTripOfferPresentationData(
            $slug,
            app()->getLocale(),
            fn () => $this->buildPresentationData($tripView, $gallery)
        );
        $availabilityCards = $this->buildAvailabilityCards($trip);
        $selectedDate = $this->resolveSelectedDate($request, $availabilityCards);
        $isYearRoundTrip = (bool) $trip->year_round_availability;
        // num_guests is intentionally not carried on crawlable links to this page (see CLAUDE.md's
        // "SEO / catalog page conventions") — fall back to the session-remembered search from the
        // catalog page the visitor came from, same as the header's location prefill does.
        $preselectedGuests = VacationListingFilter::fromRequest($request->query())->numGuests;
        if ($preselectedGuests === null) {
            $sessionGuests = $this->searchState->current()['numGuests'];
            $preselectedGuests = $sessionGuests !== '' ? (int) $sessionGuests : null;
        }

        $tripOfferData = [
            'gallery' => $gallery['all'] ?? [],
            'map' => $this->getMapDataForScript($tripView),
        ];

        return view('pages.trips.show', [
            'tripView' => $tripView,
            'productMetaDescription' => $this->metaDescriptions->forTrip($tripView),
            'gallery' => $gallery,
            ...$presentation,
            'availabilityCards' => $availabilityCards,
            'tripOfferData' => $tripOfferData,
            'selectedDate' => $selectedDate,
            'isYearRoundTrip' => $isYearRoundTrip,
            'isDraft' => $isDraft,
            'minBookingDate' => now()->toDateString(),
            'initialBookingDate' => $selectedDate ?? '',
            'contactModalTitle' => !empty($tripView['title']) ? '' . $tripView['title'] : '',
            'reviewSection' => $this->reviewSections->vacation($this->vacationReviews->listingReviews(VacationReviewService::TYPE_TRIP, $trip->id)),
            'reviewStats' => $this->vacationReviewStats->forListing(VacationReviewService::TYPE_TRIP, $trip->id),
            'canonicalUrl' => $isDraft ? null : route('vacations.trips.show', $slug),
            'structuredData' => $isDraft ? null : $this->structuredData->trip($trip, route('vacations.trips.show', $trip->slug)),
            'preselectedGuests' => $preselectedGuests,
            // Booking card guest stepper; the checkout clamps it to the trip's group size.
            'initialGuests' => max(1, min(TripCheckoutOffer::DEFAULT_MAX_PERSONS, (int) ($preselectedGuests ?? 1))),
            'checkoutUrl' => route('checkout.trip.show', $slug),
        ]);
    }

    private function resolveSelectedDate(Request $request, array $availabilityCards): ?string
    {
        $candidate = $request->query('departure_date');
        if (!is_string($candidate) || $candidate === '') {
            $candidate = Session::get('selected_date');
        }

        if (!is_string($candidate) || $candidate === '') {
            return null;
        }

        // Only allow selecting future, non-fully-booked dates shown on the page.
        $allowed = [];
        foreach ($availabilityCards as $card) {
            $date = $card['departure_date'] ?? null;
            $status = $card['availability_status'] ?? null;
            if (is_string($date) && $date !== '' && $status !== 'fully_booked') {
                $allowed[$date] = true;
            }
        }

        if (!isset($allowed[$candidate])) {
            return null;
        }

        Session::put('selected_date', $candidate);
        return $candidate;
    }

    private function getMapDataForScript(array $tripView): ?array
    {
        $lat = $tripView['coordinates']['lat'] ?? null;
        $lng = $tripView['coordinates']['lng'] ?? null;
        if ($lat === null || $lng === null || ! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }
        return [
            'lat' => (float) $lat,
            'lng' => (float) $lng,
            'title' => $tripView['title'] ?? '',
        ];
    }

    private function buildGallery(Trip $trip): array
    {
        $thumbnail = $this->normalizeImagePath($trip->thumbnail_path);

        $galleryImages = $trip->gallery_images ?? [];
        if (is_string($galleryImages)) {
            $decoded = json_decode($galleryImages, true);
            $galleryImages = is_array($decoded) ? $decoded : [];
        }

        $galleryImages = array_map(function ($path) {
            return $this->normalizeImagePath($path);
        }, $galleryImages);

        $allImages = array_values(array_filter(array_unique(array_merge(
            [$thumbnail],
            $galleryImages
        ))));

        if (empty($allImages)) {
            return [
                'primaryImage' => null,
                'topRightImages' => [],
                'bottomStripImages' => [],
                'remainingGalleryCount' => 0,
                'all' => [],
            ];
        }

        $primaryImage = $allImages[0];
        $topRightImages = array_slice($allImages, 1, 2);
        $bottomStripImages = array_slice($allImages, 3, 5);
        $remainingGalleryCount = max(0, count($allImages) - 8);

        return [
            'primaryImage' => $primaryImage,
            'topRightImages' => $topRightImages,
            'bottomStripImages' => $bottomStripImages,
            'remainingGalleryCount' => $remainingGalleryCount,
            'all' => $allImages,
        ];
    }

    private function buildAvailabilityCards(Trip $trip): array
    {
        if ($trip->year_round_availability) {
            return [[
                'year_round'          => true,
                'availability_status' => 'available',
                'spots_available'     => null,
            ]];
        }

        $durationDays = $trip->duration_days ?? null;

        $dates = $trip->availabilityDates()
            ->where('departure_date', '>=', now()->toDateString())
            ->orderBy('departure_date')
            ->get();

        return $dates->map(function ($availability) use ($durationDays) {
            $date = $availability->departure_date;
            $spots = $availability->spots_available;
            $availabilityStatus = $this->deriveAvailabilityStatus($spots);

            $returnDate = null;
            if ($date && $durationDays && $durationDays > 0) {
                $returnDate = $date->copy()->addDays((int) $durationDays);
            }

            $locale = app()->getLocale();
            $formatShort = function ($d) use ($locale) {
                if (!$d) return null;
                try {
                    return $d->copy()->locale($locale)->isoFormat('DD. MMM YYYY');
                } catch (Throwable $e) {
                    // Fallback (English month abbreviations)
                    return $d->format('d. M Y');
                }
            };

            return [
                'month' => $date ? $date->copy()->locale($locale)->isoFormat('MMM') : null,
                'day' => $date ? $date->format('d') : null,
                'weekday' => $date ? $date->copy()->locale($locale)->isoFormat('ddd') : null,
                'date_formatted' => $formatShort($date),
                'departure_date' => $date?->toDateString(),
                'return_date_formatted' => $formatShort($returnDate),
                'spots_available' => $spots,
                'availability_status' => $availabilityStatus,
                'is_limited' => $spots !== null && $spots > 0 && $spots < $this->almostFullThreshold,
            ];
        })->toArray();
    }

    /**
     * Derive availability status from spots_available (from admin panel).
     * fully_booked: 0 spots; almost_full: 1 spot; available: 2+ or null.
     */
    private function deriveAvailabilityStatus(?int $spots): string
    {
        if ($spots === 0) {
            return 'fully_booked';
        }
        if ($spots !== null && $spots < $this->almostFullThreshold) {
            return 'limited';
        }
        return 'available';
    }

    private function normalizeImagePath(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        return media_url($path);
    }

    private function buildPresentationData(array $tripView, array $gallery): array
    {
        $includedItems = array_values(array_filter((array) ($tripView['included'] ?? []), fn ($item) => $this->isFilled(is_array($item) ? ($item['label'] ?? null) : $item)));
        $excludedItems = array_values(array_filter((array) ($tripView['excluded'] ?? []), fn ($item) => $this->isFilled(is_array($item) ? ($item['label'] ?? null) : $item)));

        $tripScheduleItems = array_values(array_filter((array) ($tripView['trip_schedule'] ?? []), function ($item): bool {
            if (!is_array($item)) {
                return false;
            }

            return $this->isFilled($item['time'] ?? null)
                || $this->isFilled($item['day_label'] ?? null)
                || $this->isFilled($item['description'] ?? null);
        }));

        $acc = (array) ($tripView['accommodation'] ?? []);
        $accRoomTypes = array_values(array_filter((array) ($acc['room_types'] ?? []), fn ($rt) => $this->isFilled($rt)));
        $accCatering = array_values(array_filter((array) ($acc['catering'] ?? []), fn ($meal) => $this->isFilled($meal)));
        $hasAccommodationContent =
            $this->isFilled($acc['name'] ?? null) ||
            $this->isFilled($acc['description'] ?? null) ||
            !empty($accRoomTypes) ||
            !empty($accCatering) ||
            $this->isFilled($acc['distance_to_water'] ?? null) ||
            $this->isFilled($acc['nearest_airport'] ?? null) ||
            $this->isFilled($acc['arrival_day'] ?? null) ||
            $this->isFilled($acc['best_arrival_options'] ?? null) ||
            $this->isFilled($acc['meeting_point'] ?? null);

        $prov = (array) ($tripView['provider'] ?? []);
        $provCertifications = array_values(array_filter((array) ($prov['certifications_list'] ?? []), fn ($cert) => $this->isFilled($cert)));
        $provGuideLanguages = array_values(array_filter((array) ($prov['guide_languages'] ?? []), fn ($lang) => $this->isFilled($lang)));
        $hasGuideContent =
            $this->isFilled($prov['photo'] ?? null) ||
            $this->isFilled($prov['name'] ?? null) ||
            $this->isFilled($prov['experience'] ?? null) ||
            !empty($provCertifications) ||
            !empty($provGuideLanguages);

        $boat = (array) ($tripView['boat'] ?? []);
        $boatFeatures = array_values(array_filter((array) ($boat['features'] ?? []), fn ($feat) => $this->isFilled($feat)));
        $hasBoatContent =
            $this->isFilled($boat['boat_type'] ?? null) ||
            $this->isFilled($boat['boat_staff'] ?? null) ||
            !empty($boatFeatures) ||
            $this->isFilled($boat['boat_information'] ?? null);

        $additionalInfoItems = array_values(array_filter((array) ($tripView['additional_info_structured'] ?? []), function ($item): bool {
            if (!is_array($item)) {
                return false;
            }

            return $this->isFilled($item['label'] ?? null) && $this->isFilled($item['value'] ?? null);
        }));

        $nonFishingActivities = array_values(array_filter((array) ($tripView['non_fishing_activities_list'] ?? []), fn ($activity) => $this->isFilled($activity)));

        return [
            'primaryImage' => $gallery['primaryImage'] ?? null,
            'topRightImages' => $gallery['topRightImages'] ?? [],
            'bottomStripImages' => $gallery['bottomStripImages'] ?? [],
            'galleryImages' => $gallery['all'] ?? [],
            'remainingGalleryCount' => $gallery['remainingGalleryCount'] ?? 0,
            'includedItems' => $includedItems,
            'excludedItems' => $excludedItems,
            'tripScheduleItems' => $tripScheduleItems,
            'acc' => $acc,
            'accRoomTypes' => $accRoomTypes,
            'accCatering' => $accCatering,
            'hasAccommodationContent' => $hasAccommodationContent,
            'prov' => $prov,
            'provCertifications' => $provCertifications,
            'provGuideLanguages' => $provGuideLanguages,
            'hasGuideContent' => $hasGuideContent,
            'boat' => $boat,
            'boatFeatures' => $boatFeatures,
            'hasBoatContent' => $hasBoatContent,
            'additionalInfoItems' => $additionalInfoItems,
            'nonFishingActivities' => $nonFishingActivities,
        ];
    }

    private function isFilled(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            $normalized = str_replace('&nbsp;', ' ', $value);
            return trim(strip_tags($normalized)) !== '';
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->isFilled($item)) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }
}

