<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateGuidingRequest;
use App\Models\Guiding;
use App\Models\Booking;
use App\Models\Method;
use App\Models\Target;
use App\Models\Water;
use App\Models\Inclussion;
use App\Models\BoatExtras;
use App\Models\ExtrasPrice;
use App\Models\GuidingBoatType;
use App\Models\GuidingBoatDescription;
use App\Models\GuidingAdditionalInformation;
use App\Models\GuidingRequirements;
use App\Models\GuidingRecommendations;
use App\Models\Language;
use App\Services\Translation\GuidingTranslationService;
use App\Services\Guiding\GuidingSeoService;
use App\Services\Media\ListingMediaPathBuilder;
use App\Services\Media\MediaTrashService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Exception;

class GuidingsController extends Controller
{
    /**
     * Allowed scalar fields for details modal (stored on guidings table or Language.json_data).
     */
    private const DETAILS_SCALAR_FIELDS = [
        'title',
        'description',
        'additional_information',
        'desc_course_of_action',
        'desc_meeting_point',
        'desc_starting_time',
        'desc_tour_unique',
    ];

    /**
     * List fields stored as JSON (guidings table keyed by id; Language.json_data as array).
     */
    private const DETAILS_LIST_FIELDS = [
        'requirements',
        'recommendations',
        'other_information',
    ];
    
    /**
     * Allowed source/target language codes for guidings (must match translation service).
     */
    private const ALLOWED_LANGUAGES = ['de', 'en', 'es', 'fr', 'it', 'nl'];

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $guidings = Guiding::with([
                'user.information',
                'languageTranslations',
            ])
            ->withCount(['bookings', 'ratings'])
            ->get();

        $totalTours = $guidings->count();
        $activeTours = $guidings->where('status', 1)->count();
        $draftTours = $guidings->where('status', 2)->count();
        $inactiveTours = $guidings->where('status', 0)->count();
        $toursWithBookings = $guidings->where('bookings_count', '>', 0)->count();

        $totalBookings = Booking::count();
        $acceptedBookings = Booking::where('status', 'accepted')->count();
        $rejectedBookings = Booking::where('status', 'rejected')->count();
        $pendingBookings = Booking::where('status', 'pending')->count();

        $decisionCount = $acceptedBookings + $rejectedBookings;

        $guidingStats = [
            'total_tours' => $totalTours,
            'active_tours' => $activeTours,
            'draft_tours' => $draftTours,
            'inactive_tours' => $inactiveTours,
            'tours_with_bookings' => $toursWithBookings,
            'total_bookings' => $totalBookings,
            'accepted_bookings' => $acceptedBookings,
            'rejected_bookings' => $rejectedBookings,
            'pending_bookings' => $pendingBookings,
            'booking_success_rate' => $decisionCount > 0 ? round(($acceptedBookings / $decisionCount) * 100, 1) : null,
            'cancellation_rate' => $decisionCount > 0 ? round(($rejectedBookings / $decisionCount) * 100, 1) : null,
            'average_bookings_per_tour' => $totalTours > 0 ? round($totalBookings / $totalTours, 2) : null,
            'booked_active_tours_ratio' => $activeTours > 0 ? round(($toursWithBookings / $activeTours) * 100, 1) : null,
        ];

        return view('admin.pages.guidings.index', compact('guidings', 'guidingStats'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $pageTitle = __('profile.creategiud');
        $locale = Config::get('app.locale');
        $nameField = $locale == 'en' ? 'name_en' : 'name';

        $modelClasses = [
            'targets' => Target::class,
            'methods' => Method::class,
            'waters' => Water::class, 
            'inclusions' => Inclussion::class,
            'boat_extras' => BoatExtras::class,
            'extras_prices' => ExtrasPrice::class,
            'guiding_boat_types' => GuidingBoatType::class,
            'guiding_boat_descriptions' => GuidingBoatDescription::class,
            'guiding_additional_infos' => GuidingAdditionalInformation::class,
            'guiding_requirements' => GuidingRequirements::class,
            'guiding_recommendations' => GuidingRecommendations::class
        ];

        $collections = [];
        foreach ($modelClasses as $key => $modelClass) {
            $collections[$key] = $modelClass::all()
            ->map(function($item) use ($nameField) {
                return [
                    'value' => $item->$nameField,
                    'id' => $item->id
                ];
            });
        }
        
        return view('admin.pages.guidings.create', array_merge($collections, ['pageTitle' => $pageTitle, 'target_redirect' => route('admin.guidings.index')]));
        // return view('admin.pages.guidings.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Send the admin to the public product page of the guiding.
     *
     * @param  \App\Models\Guiding  $guiding
     * @return \Illuminate\Http\RedirectResponse
     */
    public function show(Guiding $guiding)
    {
        // Legacy / colliding slugs make the public offer URL unreachable or ambiguous.
        $guidingSeo = app(GuidingSeoService::class);
        $uniqueSlug = $guidingSeo->ensureUniqueSlug($guiding);
        if ($guiding->slug !== $uniqueSlug) {
            $guiding->slug = $uniqueSlug;
            $guiding->save();
        }

        return redirect()->route('guidings.show', $guiding->slug);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Guiding  $guiding
     * @return \Illuminate\Http\Response
     */
    public function edit(Guiding $guiding)
    {
        // Load necessary relationships
        $guiding->load([
            'guidingTargets', 'guidingWaters', 'guidingMethods', 
            'fishingTypes', 'fishingFrom'
        ]);

        // Prepare data for the form
        $formData = [
            'id' => $guiding->id,
            'is_update' => 1,
            'status' => $guiding->status,
            'user_id' => $guiding->user_id,
            //step1
            'title' => $guiding->title,
            'location' => $guiding->location,
            'latitude' => $guiding->lat,
            'longitude' => $guiding->lng,
            'country' => $guiding->country,
            'city' => $guiding->city,
            'region' => $guiding->region,
            'gallery_images' => $guiding->gallery_images,
            'thumbnail_path' => $guiding->thumbnail_path,

            //step 2
            'type_of_fishing' => $guiding->is_boat ? 'boat' : 'shore',
            'boat_type' => $guiding->boat_type,
            'boat_information' => $guiding->getBoatInformationAttribute(),
            'boat_extras' => $guiding->getBoatExtras(),

            //step 3
            'target_fish' => $guiding->getTargetFishNames(),
            'methods' => $guiding->getFishingMethodNames(),
            'water_types' => $guiding->getWaterNames(),

            //step 4
            'inclusions' => $guiding->getInclusionNames(),
            'fishing_type' => $guiding->fishing_type_id,

            //step 5
            'long_description' => $guiding->description,
            'desc_course_of_action' => $guiding->desc_course_of_action,
            'desc_starting_time' => $guiding->desc_starting_time,
            'desc_departure_time' => json_decode($guiding->desc_departure_time, true),
            'desc_meeting_point' => $guiding->desc_meeting_point,
            'desc_tour_unique' => $guiding->desc_tour_unique,
            
            //step 6
            'requirements' => $guiding->getRequirementsAttribute(),
            'recommendations' => $guiding->getRecommendationsAttribute(),
            'other_information' => $guiding->getOtherInformationAttribute(),

            //step 7
            'tour_type' => trim($guiding->tour_type),
            'duration' => $guiding->duration,
            'duration_type' => $guiding->duration_type,
            'no_guest' => $guiding->max_guests,
            // 'min_guests' => $guiding->min_guests,
            'price_type' => $guiding->price_type,
            'price' => $guiding->price,
            'prices' => json_decode($guiding->prices, true),
            'pricing_extra' => $guiding->getPricingExtraAttribute(),

            //step 8
            'allowed_booking_advance' => $guiding->allowed_booking_advance,
            'booking_window' => $guiding->booking_window,
            'seasonal_trip' => $guiding->seasonal_trip,
            'months' => json_decode($guiding->months, true),
            'other_boat_info' => $guiding->additional_information,
            'weekday_availability' => $guiding->weekday_availability,
            'weekdays' => json_decode($guiding->weekdays, true),
            'voucher_enabled' => $guiding->acceptsVouchers(),
        ];

        $locale = Config::get('app.locale');
        $nameField = $locale == 'en' ? 'name_en' : 'name';

        $modelClasses = [
            'targets' => Target::class,
            'methods' => Method::class,
            'waters' => Water::class,
            'inclusions' => Inclussion::class,
            'boat_extras' => BoatExtras::class,
            'extras_prices' => ExtrasPrice::class,
            'guiding_boat_types' => GuidingBoatType::class,
            'guiding_boat_descriptions' => GuidingBoatDescription::class,
            'guiding_additional_infos' => GuidingAdditionalInformation::class,
            'guiding_requirements' => GuidingRequirements::class,
            'guiding_recommendations' => GuidingRecommendations::class
        ];

        $collections = [];
        foreach ($modelClasses as $key => $modelClass) {
            $collections[$key] = $modelClass::all()
            ->map(function($item) use ($nameField, $key) {
                return [
                    'value' => $item->$nameField,
                    'id' => $item->id
                ];

            });
        }

        $pageTitle = __('profile.editguiding');
        $trashedImages = app(MediaTrashService::class)->listForEntity('guidings', (int) $guiding->id);
        $trashRetentionDays = app(MediaTrashService::class)->retentionDays();

        return view('admin.pages.guidings.edit', array_merge(
            [
                'formData' => $formData,
                'pageTitle' => $pageTitle,
                'target_redirect' => route('admin.guidings.index'),
                'trashedImages' => $trashedImages,
                'trashRetentionDays' => $trashRetentionDays,
            ],
            $collections
        ));
    }

    /**
     * Restore missing guiding gallery files from the media trash folder.
     */
    public function restoreImages(
        Guiding $guiding,
        MediaTrashService $trash,
        ListingMediaPathBuilder $paths,
    ) {
        $gallery = json_decode($guiding->gallery_images ?? '[]', true) ?? [];
        if (! is_array($gallery)) {
            $gallery = [];
        }

        $result = $trash->restoreMissingGallery(
            $gallery,
            'guidings',
            (int) $guiding->id,
            $paths->entityDirectory('guiding', (int) $guiding->id)
        );

        if ($result['gallery'] !== []) {
            $guiding->gallery_images = json_encode($result['gallery']);
            $thumbnail = (string) ($guiding->thumbnail_path ?? '');
            if ($thumbnail === '' || ! media_exists($thumbnail)) {
                $guiding->thumbnail_path = $result['gallery'][0];
            }
            $guiding->save();
        }

        $count = count($result['restored']);
        $message = $count > 0
            ? __('admin.guidings.restore_images_success', ['count' => $count])
            : __('admin.guidings.restore_images_none');

        return redirect()
            ->route('admin.guidings.edit', $guiding)
            ->with($count > 0 ? 'success' : 'warning', $message);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Guiding  $guiding
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateGuidingRequest $request, Guiding $guiding)
    {
       $data = $request->validated();

       $guiding->update($data);

       return redirect()->route('admin.guidings.index');
    }

    /**
     * Return guiding text details for the modal: main language from guidings table,
     * other languages from languages.json_data (type = guidings, source_id = guiding.id).
     */
    public function details(Guiding $guiding)
    {
        $mainLanguage = $guiding->language ?? 'de';
        $main = $this->buildGuidingTextPayload($guiding);

        $translations = [];
        $languageRecords = Language::where('source_id', (string) $guiding->id)
            ->where('type', 'guidings')
            ->get();

        foreach ($languageRecords as $record) {
            $jsonData = $record->json_data;
            if (! is_array($jsonData)) {
                $jsonData = is_string($jsonData) ? json_decode($jsonData, true) : [];
            }
            $translations[$record->language] = $this->mergeTranslationWithMain($main, is_array($jsonData) ? $jsonData : []);
        }

        return response()->json([
            'main_language' => $mainLanguage,
            'main' => $main,
            'translations' => $translations,
            'available_languages' => array_values(array_unique(array_merge([$mainLanguage], array_keys($translations)))),
        ]);
    }

    /**
     * Merge a translation's json_data over the main-language payload for modal
     * display. List fields (other_information/requirements/recommendations) are
     * merged item-by-item, keyed by id: use the translated entry for an id when
     * one exists, otherwise fall back to the main-language entry. A plain
     * array_merge would let json_data's whole-array value for a list field win
     * outright — including an empty array, written whenever a translation run
     * never populated that field, which silently blanked out populated
     * main-language data — and even a partially-translated list would hide
     * every item that hadn't been translated yet instead of falling back to
     * the main-language item.
     */
    private function mergeTranslationWithMain(array $main, array $jsonData): array
    {
        $merged = array_merge($main, $jsonData);

        foreach (self::DETAILS_LIST_FIELDS as $field) {
            $mainList = is_array($main[$field] ?? null) ? $main[$field] : [];
            if (empty($mainList)) {
                continue;
            }

            $translatedById = [];
            foreach (Guiding::translatedListRows($jsonData[$field] ?? []) as $item) {
                $translatedById[(string) $item['id']] = $item;
            }

            $merged[$field] = array_map(function ($mainItem) use ($translatedById) {
                if (! is_array($mainItem) || ! isset($mainItem['id'])) {
                    return $mainItem;
                }

                // Merge (not replace) so a translated id/value row keeps the main row's name.
                $translatedItem = $translatedById[(string) $mainItem['id']] ?? null;

                return $translatedItem !== null ? array_merge($mainItem, $translatedItem) : $mainItem;
            }, $mainList);
        }

        return $merged;
    }

    /**
     * Find the main-language list entry (id/name/value) for a given list field
     * and id, used to seed a translated row the first time it's edited.
     */
    private function findMainListEntry(Guiding $guiding, string $field, $listId): ?array
    {
        if ($listId === null || $listId === '') {
            return null;
        }

        $main = $this->buildGuidingTextPayload($guiding)[$field] ?? [];
        foreach ($main as $item) {
            if (is_array($item) && isset($item['id']) && (string) $item['id'] === (string) $listId) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Update a single field from the details modal (main table or translation).
     * Does not touch any other columns/keys.
     */
    public function updateDetailsField(Request $request, Guiding $guiding)
    {
        $mainLanguage = $guiding->language ?? 'de';
        $language = $request->input('language');
        $field = $request->input('field');
        $value = $request->input('value');

        $scalarFields = self::DETAILS_SCALAR_FIELDS;
        $listFields = self::DETAILS_LIST_FIELDS;

        $isListField = in_array($field, $listFields, true);
        $isScalarField = in_array($field, $scalarFields, true);

        $rules = [
            'language' => ['required', 'string', 'size:2'],
            'field'    => ['required', 'string', Rule::in(array_merge($scalarFields, $listFields))],
            'value'    => ['nullable', 'string'],
        ];
        if ($isListField) {
            $rules['list_index'] = ['nullable', 'integer', 'min:0'];
            $rules['list_id']    = ['nullable', 'string'];
        }
        $validated = $request->validate($rules);

        $language = $validated['language'];
        $field = $validated['field'];
        $value = $validated['value'] ?? '';

        if ($language === $mainLanguage) {
            // Save to guidings table only (single column / single list entry)
            if ($isScalarField) {
                if (! in_array($field, $scalarFields, true)) {
                    return response()->json(['error' => 'Invalid field'], 422);
                }
                $guiding->{$field} = $value;
                $guiding->save();
            } else {
                // List field on main table: raw attribute is JSON keyed by id (from DB to avoid accessor)
                $raw = DB::table('guidings')->where('id', $guiding->id)->value($field);
                $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
                if (! is_array($decoded)) {
                    $decoded = [];
                }
                $listId = $request->input('list_id');
                if ($listId !== null && $listId !== '') {
                    if (isset($decoded[$listId])) {
                        $entry = $decoded[$listId];
                        if (is_array($entry)) {
                            $decoded[$listId]['value'] = $value;
                        } else {
                            $decoded[$listId] = $value;
                        }
                    }
                    $guiding->setAttribute($field, $decoded);
                    $guiding->save();
                } else {
                    return response()->json(['error' => 'list_id required for list field on main language'], 422);
                }
            }
        } else {
            // Save to Language table (json_data) – only update the one key/index
            $record = Language::where('source_id', (string) $guiding->id)
                ->where('type', 'guidings')
                ->where('language', $language)
                ->first();

            $jsonData = $record ? (is_array($record->json_data) ? $record->json_data : json_decode($record->json_data, true)) : [];
            if (! is_array($jsonData)) {
                $jsonData = [];
            }

            if ($isScalarField) {
                $jsonData[$field] = $value;
                $payload = $jsonData;
            } else {
                $listId = $request->input('list_id');
                if ($listId === null || $listId === '') {
                    return response()->json(['error' => 'list_id required for list field in translation'], 422);
                }

                // Normalize to id-carrying rows: auto-translation stores an id-keyed dict, and
                // array_values() on that dropped every id so edits never matched a row.
                $arr = Guiding::translatedListRows($jsonData[$field] ?? []);

                $targetIndex = null;
                foreach ($arr as $i => $item) {
                    if (is_array($item) && isset($item['id']) && (string) $item['id'] === (string) $listId) {
                        $targetIndex = $i;
                        break;
                    }
                }

                if ($targetIndex !== null) {
                    $item = $arr[$targetIndex];
                    if (is_array($item)) {
                        $item['value'] = $value;
                        $arr[$targetIndex] = $item;
                    } else {
                        $arr[$targetIndex] = $value;
                    }
                } else {
                    // This id has never been translated before (the translation's
                    // list is empty or shorter than the main list) — seed the row
                    // from the main-language entry instead of silently dropping the
                    // edit, which is what happened when this only matched by a
                    // positional list_index into a (possibly still-empty) array.
                    $mainEntry = $this->findMainListEntry($guiding, $field, $listId);
                    $arr[] = $mainEntry
                        ? array_merge($mainEntry, ['value' => $value])
                        : ['id' => $listId, 'value' => $value];
                }

                $jsonData[$field] = $arr;
                $payload = $jsonData;
            }

            Language::updateOrCreate(
                [
                    'source_id' => (string) $guiding->id,
                    'type'      => 'guidings',
                    'language'  => $language,
                ],
                [
                    'title'     => $payload['title'] ?? ($record ? $record->title : $guiding->title),
                    'json_data' => $payload,
                ]
            );

            $cacheKey = 'guiding_translation_' . $guiding->id . '_' . $language;
            Cache::forget($cacheKey);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Build text fields from the guiding (main language) for modal display.
     */
    private function buildGuidingTextPayload(Guiding $guiding): array
    {
        // requirements/recommendations/other_information/pricing_extra go through
        // Guiding accessors that return an Illuminate\Support\Collection, not the
        // raw array — normalize to a plain array so downstream is_array() checks
        // (mergeTranslationWithMain, findMainListEntry) see the real content
        // instead of silently treating it as empty/absent.
        $normalizeList = function ($value) {
            if (is_string($value)) {
                return json_decode($value, true);
            }
            if ($value instanceof Collection) {
                return $value->values()->all();
            }
            return $value;
        };

        $inclusions = $normalizeList($guiding->inclusions);
        $requirements = $normalizeList($guiding->requirements);
        $recommendations = $normalizeList($guiding->recommendations);
        $otherInformation = $normalizeList($guiding->other_information);
        $pricingExtra = $normalizeList($guiding->pricing_extra);

        // Only text-based fields from multi-step-form (no location/city/region/country, no departure_times).
        return array_filter([
            'title' => $guiding->title,
            'description' => $guiding->description,
            'additional_information' => $guiding->additional_information,
            'desc_course_of_action' => $guiding->desc_course_of_action,
            'desc_meeting_point' => $guiding->desc_meeting_point,
            'desc_starting_time' => $guiding->desc_starting_time,
            'desc_tour_unique' => $guiding->desc_tour_unique,
            'inclusions' => $inclusions,
            'requirements' => $requirements,
            'recommendations' => $recommendations,
            'other_information' => $otherInformation,
            'pricing_extra' => $pricingExtra,
        ], function ($v) {
            return $v !== null && $v !== '';
        });
    }

    public function changeGuidingStatus($id)
    {
        $guiding = Guiding::find($id);
        if($guiding->status === 1) {
            $guiding->status = 0;
        } else {
            $guiding->status = 1;
        }
        $guiding->save();
        return back()->with('success', __('admin.flash.status_updated'));
    }

    /**
     * Update the source language of a guiding (main content language).
     * Used so the translation command knows the correct source when translating.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Guiding  $guiding
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function updateLanguage(Request $request, Guiding $guiding)
    {
        $validated = $request->validate([
            'language' => ['required', 'string', 'size:2', Rule::in(self::ALLOWED_LANGUAGES)],
        ]);

        if ($guiding->language !== $validated['language']) {
            app(GuidingTranslationService::class)->changeSourceLanguage($guiding, $validated['language']);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('admin.guiding_source_language_set', ['lang' => strtoupper($validated['language'])]),
                'language' => $guiding->language,
            ]);
        }

        return back()->with('success', __('admin.guiding_source_language_set', ['lang' => strtoupper($validated['language'])]));
    }

    /**
     * Trigger translation for a guiding into the given languages (or missing only).
     * POST admin/guidings/{guiding}/translate?languages=en,de or no query to translate all missing (default targets: en, de).
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Guiding  $guiding
     * @return \Illuminate\Http\JsonResponse
     */
    public function translate(Request $request, Guiding $guiding)
    {
        $service = app(GuidingTranslationService::class);
        $targetLanguages = GuidingTranslationService::defaultTargetLanguages();

        if ($request->filled('languages')) {
            $requested = is_array($request->languages) ? $request->languages : explode(',', $request->languages);
            $targetLanguages = array_values(array_unique(array_map('trim', $requested)));
        }

        $missing = $service->getMissingLanguages($guiding, $targetLanguages);
        if (empty($missing)) {
            return response()->json([
                'success' => true,
                'message' => __('No missing translations for this guiding.'),
                'translated' => [],
            ]);
        }

        $engine = $request->filled('engine') ? (string) $request->input('engine') : null;

        $guiding->load(['user', 'guidingTargets', 'guidingMethods', 'guidingWaters']);
        $translated = [];
        $failed = [];

        foreach ($missing as $lang) {
            try {
                if ($service->translateGuiding($guiding, $lang, $engine)) {
                    $translated[] = $lang;
                } else {
                    $failed[] = $lang;
                }
            } catch (Exception $e) {
                $failed[] = $lang;
            }
        }

        if (!empty($translated)) {
            $service->markContentUpdated($guiding);
        }

        return response()->json([
            'success' => empty($failed),
            'message' => empty($failed)
                ? __('Translations created for :langs.', ['langs' => strtoupper(implode(', ', $translated))])
                : __('Translated :ok; failed: :fail.', ['ok' => implode(', ', $translated), 'fail' => implode(', ', $failed)]),
            'translated' => $translated,
            'failed' => $failed,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Guiding  $guiding
     * @return \Illuminate\Http\Response
     */
    public function destroy(Guiding $guiding)
    {
        //
    }

    /**
     * Search guidings for Select2 AJAX (e.g. camp form).
     * Returns active guidings (status=1) matching search by ID or title; paginated.
     *
     * @param  \Illuminate\Http\Request  $request  expects 'q' (search term), optional 'page'
     * @return \Illuminate\Http\JsonResponse
     */
    public function searchForSelect(Request $request)
    {
        $perPage = 30;
        $q = $request->input('q', '');
        $page = (int) $request->input('page', 1);

        $query = Guiding::where('status', 1)
            ->orderBy('title')
            ->select('id', 'title');

        if (trim($q) !== '') {
            $term = trim($q);
            if (is_numeric($term)) {
                $query->where('id', (int) $term);
            } else {
                $query->where('title', 'like', '%' . $term . '%');
            }
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $results = $paginator->getCollection()->map(function ($guiding) {
            $title = $guiding->title ?: '-';
            return [
                'id' => (string) $guiding->id,
                'text' => '(' . $guiding->id . ') | ' . $title,
            ];
        })->values()->all();

        return response()->json([
            'results' => $results,
            'pagination' => [
                'more' => $paginator->hasMorePages(),
            ],
        ]);
    }
}
