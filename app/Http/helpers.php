<?php

use App\Contracts\Media\MediaProcessorInterface;
use App\Models\CategoryEntity;
use App\Models\CategoryPage;
use App\Models\User;
use App\Services\CategoryPage\CategoryListingThumbnailFallback;
use App\Services\Guide\GuideProfilePhotoService;
use App\Services\Media\ListingMediaPathBuilder;
use App\Services\Media\ListingMediaStorageRegistry;
use App\Services\Media\ManagedMediaPathMatcher;
use App\Services\Media\MediaPathResolver;
use App\Services\Media\MediaTrashService;
use App\Services\Media\MediaUrlResolver;
use App\Services\Media\MediaWriteStorageResolver;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use App\Models\Location;
use Illuminate\Http\Request;

if (!function_exists('two')) {
    function two($number) {
        return number_format($number, 2, ',', '.');
    }
}

if (!function_exists('vacation_fish_tags')) {
    /**
     * @param  array<int, mixed>  $tags
     * @return array<int, string>
     */
    function vacation_fish_tags(array $tags): array
    {
        return collect($tags)
            ->flatMap(function ($tag) {
                if (is_array($tag)) {
                    $value = trim((string) ($tag['name'] ?? $tag['value'] ?? ''));

                    return $value !== '' ? [$value] : [];
                }

                $value = trim((string) $tag);
                if ($value === '') {
                    return [];
                }

                if (str_contains($value, ',')) {
                    return array_values(array_filter(array_map('trim', explode(',', $value))));
                }

                return [$value];
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}

if (!function_exists('vacation_camp_facility_icon')) {
    function vacation_camp_facility_icon(string $label): string
    {
        $key = strtolower($label);

        return match (true) {
            str_contains($key, 'park') => 'assets/images/icons/pa.png',
            str_contains($key, 'boat ramp')
                || str_contains($key, 'rampe')
                || str_contains($key, 'steg')
                || str_contains($key, 'jetty')
                || str_contains($key, 'mooring')
                || str_contains($key, 'anleg') => 'assets/images/icons/sea.png',
            str_contains($key, 'pool')
                || str_contains($key, 'whirlpool')
                || str_contains($key, 'schwimm') => 'assets/images/icons/water-waves.png',
            str_contains($key, 'fish') => 'assets/images/icons/fish.png',
            str_contains($key, 'barbecue')
                || str_contains($key, 'grill') => 'assets/images/icons/check.png',
            str_contains($key, 'charg') => 'assets/images/icons/check.png',
            str_contains($key, 'reception')
                || str_contains($key, 'rezeption') => 'assets/images/icons/information.png',
            default => 'assets/images/icons/check.png',
        };
    }
}

if (!function_exists('vacation_camp_availability_icon')) {
    function vacation_camp_availability_icon(string $label): string
    {
        $key = strtolower($label);

        return match (true) {
            str_contains($key, 'boat') || str_contains($key, 'boot') => 'assets/images/icons/sea.png',
            str_contains($key, 'guid') => 'assets/images/icons/fishing-man.png',
            default => 'assets/images/icons/check.png',
        };
    }
}

if (!function_exists('vacation_availability_item')) {
    /**
     * @return array{label: string, available: bool, icon: ?string}
     */
    function vacation_availability_item(mixed $item): array
    {
        if (is_array($item)) {
            $label = trim((string) ($item['label'] ?? ''));
            $available = array_key_exists('available', $item)
                ? (bool) $item['available']
                : true;

            return [
                'label' => $label,
                'available' => $available,
                'icon' => $available ? 'assets/images/icons/check.png' : null,
            ];
        }

        $label = trim((string) $item);

        return [
            'label' => $label,
            'available' => true,
            'icon' => 'assets/images/icons/check.png',
        ];
    }
}

if (!function_exists('twoString')) {
    function twoString($number) {
        return number_format($number, 2, '.');
    }
}

if (!function_exists('one')) {
    function one($number) {
        $formatted = number_format($number, 1, ',', '.');
        // Remove .0 if the decimal is .0
        if (substr($formatted, -2) === ',0') {
            return substr($formatted, 0, -2);
        }
        return $formatted;
    }
}

if(!function_exists('slugify')) {
    function slugify($text)
    {
        // replace non letter or digits by -
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);

        // transliterate
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);

        // remove unwanted characters
        $text = preg_replace('~[^-\w]+~', '', $text);

        // trim
        $text = trim($text, '-');

        // remove duplicate -
        $text = preg_replace('~-+~', '-', $text);

        // lowercase
        $text = strtolower($text);

        if (empty($text)) {
            return 'n-a';
        }
        return $text;
    }
}

if (!function_exists('getLocalizedValue')) {
    function getLocalizedValue($model) {
        $locale = app()->getLocale();

        if($locale == 'de'){
            return $model->name;
        }
        if($locale == 'en'){
            if(isset($model->name_en) && !empty($model->name_en)){
                return $model->name_en;
            }else{
                return $model->name;
            }
        }

    }
}

if (!function_exists('media_upload')) {
    function media_upload($file, $directory = 'uploads', $filename = null, $quality = 75, $id = null)
    {
        $registry = app(ListingMediaStorageRegistry::class);
        $listingStorage = $registry->forDirectory($directory);

        if ($listingStorage !== null) {
            return $listingStorage->upload($file, $filename, $quality, $id, $directory);
        }

        $processor = app(MediaProcessorInterface::class);
        $writeStorage = app(MediaWriteStorageResolver::class);

        $path = $processor->process($file, $directory, $filename, $quality, $id, $writeStorage->forUploads());
        app(MediaPathResolver::class)->forgetExistsCache($path);

        return $path;
    }
}

if (!function_exists('media_delete')) {
    function media_delete($path)
    {
        $path = str_replace('//', '/', (string) $path);

        $registry = app(ListingMediaStorageRegistry::class);
        $directory = explode('/', ltrim($path, '/'), 2)[0] ?? '';
        $listingStorage = $registry->forDirectory($directory);

        if ($listingStorage !== null) {
            $deleted = $listingStorage->delete($path);
        } else {
            $localStorage = app('media.local_storage');
            $deleted = $localStorage->delete($path);
        }

        app(MediaPathResolver::class)->forgetExistsCache($path);

        return $deleted;
    }
}

if (!function_exists('media_backup_paths')) {
    /**
     * Copy live listing media into `_trash` without deleting the live objects.
     * Use before gallery DB updates so Spaces always has a recoverable snapshot.
     *
     * @param  array<int, mixed>  $paths
     * @return array<int, string>
     */
    function media_backup_paths(array $paths): array
    {
        return app(MediaTrashService::class)->backupMany($paths);
    }
}

if (!function_exists('media_trash_paths')) {
    /**
     * Move listing media into the recycle bin after a successful DB commit.
     * Paths still referenced by $keepPaths are skipped.
     *
     * @param  array<int, mixed>  $paths
     * @param  array<int, mixed>  $keepPaths
     * @return array<int, string>
     */
    function media_trash_paths(array $paths, array $keepPaths = []): array
    {
        return app(MediaTrashService::class)->trashMany($paths, $keepPaths);
    }
}

if (!function_exists('media_move')) {
    /**
     * Move a media file between paths (works on local disk and DigitalOcean Spaces).
     */
    function media_move(string $fromPath, string $toPath): string
    {
        $pathResolver = app(MediaPathResolver::class);
        $writeStorageResolver = app(MediaWriteStorageResolver::class);

        $from = $pathResolver->normalizePath($fromPath);
        $to = $pathResolver->normalizePath($toPath);

        if ($from === $to) {
            return $toPath;
        }

        $contents = $pathResolver->read($from);
        if ($contents === '') {
            return $fromPath;
        }

        $writeStorage = $writeStorageResolver->forUploads();
        $writeStorage->write($to, $contents, [
            'visibility' => config('media_storage.object_visibility', 'public'),
        ]);
        media_delete($from);

        $pathResolver->forgetExistsCache($fromPath);
        $pathResolver->forgetExistsCache($toPath);

        return $to;
    }
}

if (!function_exists('media_url')) {
    function media_url(?string $path, ?string $placeholder = 'images/placeholder_guide.jpg'): string
    {
        return app(MediaUrlResolver::class)->resolve($path, $placeholder);
    }
}

if (! function_exists('guide_profile_photo_url')) {
    /**
     * Guide avatar URL: stored profile photo when the file exists, otherwise a listing image.
     */
    function guide_profile_photo_url($user = null, $listing = null): string
    {
        $resolved = $user instanceof User ? $user : null;

        return app(GuideProfilePhotoService::class)->url($resolved, $listing);
    }
}

if (! function_exists('category_tile_thumbnail')) {
    /**
     * CMS thumbnail when present, otherwise one listing photo for that category.
     */
    function category_tile_thumbnail(
        ?string $ownPath,
        string $kind,
        string|int $identifier,
        ?string $countryIso = null,
    ): string {
        return app(CategoryListingThumbnailFallback::class)->url($ownPath, $kind, $identifier, $countryIso);
    }
}

if (! function_exists('category_entity_tile_thumbnail')) {
    function category_entity_tile_thumbnail(CategoryEntity $entity): string
    {
        return app(CategoryListingThumbnailFallback::class)->forEntity($entity);
    }
}

if (! function_exists('category_page_tile_thumbnail')) {
    function category_page_tile_thumbnail(CategoryPage $page): string
    {
        return app(CategoryListingThumbnailFallback::class)->forPage($page);
    }
}

if (!function_exists('media_exists')) {
    function media_exists(?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        return app(MediaPathResolver::class)->exists($path);
    }
}

if (!function_exists('media_path_usable')) {
    /**
     * Whether a stored media path can be displayed (local public file or managed object-storage path).
     */
    function media_path_usable(?string $path): bool
    {
        if ($path === null || trim($path) === '') {
            return false;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return true;
        }

        $normalized = app(MediaPathResolver::class)->normalizePath($path);

        if (app(ManagedMediaPathMatcher::class)->matches($normalized)) {
            return true;
        }

        return file_exists(public_path($normalized));
    }
}

if (!function_exists('media_listing_directory')) {
    /**
     * Resolve upload directory for a listing: {folder}/{id} or {folder}/temp.
     */
    function media_listing_directory(string $listingKey, ?int $entityId = null): string
    {
        return app(ListingMediaPathBuilder::class)->entityDirectory($listingKey, $entityId);
    }
}

/**
 * Override Laravel's asset() so managed media paths resolve directly to the DO CDN
 * (no remote exists check when MEDIA_URL_SKIP_EXISTS=true). Static assets unchanged.
 *
 * Defined here (composer autoload) so it takes precedence over the framework helper.
 */
if (! function_exists('asset')) {
    function asset($path, $secure = null)
    {
        if (! is_string($path) || $path === '') {
            return app('url')->asset($path, $secure);
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        try {
            if (app()->bound(ManagedMediaPathMatcher::class)) {
                $matcher = app(ManagedMediaPathMatcher::class);
                if ($matcher->matches($path)) {
                    return media_url($path);
                }
            }
        } catch (Throwable) {
            // Application not fully booted; fall through to default asset URL.
        }

        return app('url')->asset($path, $secure);
    }
}

if (!function_exists('getCoordinatesFromLocation')) {
    function getCoordinatesFromLocation(string $location, bool $cityCheck = false): ?array 
    {
        try {
            $client = new Client();
            $response = $client->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'query' => [
                    'address' => $location,
                    'key' => config('services.google_maps.api_key')
                ]
            ]);

            $data = json_decode($response->getBody(), true);

            if ($data['status'] === 'OK') {
                $result = $data['results'][0];
                $location = $result['geometry']['location'];
                
                $parsedResult = [
                    'lat' => $location['lat'],
                    'lng' => $location['lng'],
                    'city' => null,
                    'country' => null,
                    'types' => []
                ];

                foreach ($result['address_components'] as $component) {
                    if (in_array('locality', $component['types'])) {
                        $parsedResult['city'] = $component['long_name'];
                    }
                    if (in_array('administrative_area_level_1', $component['types'])) {
                        // Use state/province capital if city not found
                        if (!$parsedResult['city']) {
                            $parsedResult['city'] = $component['long_name'];
                        }
                    }
                    if (in_array('country', $component['types'])) {
                        $parsedResult['country'] = $component['long_name'];
                        // If no city foun
                        if (!$parsedResult['city'] && $cityCheck) {
                            $capitalResponse = $client->get('https://maps.googleapis.com/maps/api/place/textsearch/json', [
                                'query' => [
                                    'query' => "{$component['long_name']} capital city",
                                    'key' => config('services.google_maps.api_key')
                                ]
                            ]);
                            $capitalData = json_decode($capitalResponse->getBody(), true);
                            if ($capitalData['status'] === 'OK' && !empty($capitalData['results'])) {
                                $parsedResult['city'] = $capitalData['results'][0]['name'];
                                return getCoordinatesFromLocation("{$parsedResult['city']}, {$component['long_name']}");
                            }
                        }
                    }
                    $parsedResult['types'][] = $component['types'][0];
                }

                return $parsedResult;
            }
        } catch (Exception $e) {
            Log::error('Google Maps API error: ' . $e->getMessage());
        }

        return null;
    }
}

if (!function_exists('getLocationDetailsGoogle')) {
    function getLocationDetailsGoogle($city = null, $country = null, $region = null): ? array 
    {
        $searchString = implode(', ', array_filter([$city, $country, $region], fn($val) => !empty($val)));

        // First check in the locations table using JSON key lookups for translated variants
        try {
            $location = Location::where(function($query) use ($city, $country, $region) {
                // Allow direct English matches first
                if (!empty($city)) {
                    $query->orWhere('city', $city);
                }
                if (!empty($country)) {
                    $query->orWhere('country', $country);
                }
                if (!empty($region)) {
                    $query->orWhere('region', $region);
                }

                // Then check if provided values exist as keys in translation JSON
                if (!empty($city)) {
                    $cityPath = '$.city."' . str_replace('"', '\\"', $city) . '"';
                    $query->orWhereRaw('JSON_EXTRACT(translation, ?) IS NOT NULL', [$cityPath]);
                }
                if (!empty($country)) {
                    $countryPath = '$.country."' . str_replace('"', '\\"', $country) . '"';
                    $query->orWhereRaw('JSON_EXTRACT(translation, ?) IS NOT NULL', [$countryPath]);
                }
                if (!empty($region)) {
                    $regionPath = '$.region."' . str_replace('"', '\\"', $region) . '"';
                    $query->orWhereRaw('JSON_EXTRACT(translation, ?) IS NOT NULL', [$regionPath]);
                }
            })
            ->select('city', 'country', 'region')
            ->first();

            if ($location && ($location->city || $location->country || $location->region)) {
                return [
                    'city' => $location->city,
                    'country' => $location->country,
                    'region' => $location->region
                ];
            }
        } catch (Exception $e) {
            Log::error('Location JSON lookup error: ' . $e->getMessage());
        }

        // If not found in DB, try to translate using Gemini
        // try {
        //     $requestTranslate = json_encode(['city' => $city, 'country' => $country, 'region' => $region]);
        //     $translationService = new \App\Services\Translation\GeminiTranslationService();
            
        //     $translationPrompt = "You are a translation API. Given a JSON with keys city, country, region, output a JSON with the same keys translated to English. Output ONLY valid JSON, no code fences or text. Input: $requestTranslate";

        //     $translatedString = $translationService->translate($translationPrompt);
        //     $translatedString = json_decode($translatedString, true);
            
        //     if (isset($translatedString['city']) && isset($translatedString['country']) && isset($translatedString['region'])) {
        //         return [
        //             'city' => $translatedString['city'],
        //             'country' => $translatedString['country'],  
        //             'region' => $translatedString['region']
        //         ];
        //     }
        // } catch (\Exception $e) {
        //     Log::error('Gemini translation error in getLocationDetailsGoogle: ' . $e->getMessage());
        // }

        if (config('location_search.google_rest_fallback', false) && ! empty($searchString)) {
            try {
                $resolved = getLocationDetails($searchString);
                if ($resolved && (isset($resolved['city']) || isset($resolved['country']) || isset($resolved['region']))) {
                    return [
                        'city' => $resolved['city'] ?? null,
                        'country' => $resolved['country'] ?? null,
                        'region' => $resolved['region'] ?? null,
                    ];
                }
            } catch (Exception $e) {
                Log::error('Google Places fallback error in getLocationDetailsGoogle: ' . $e->getMessage());
            }
        }

        return null;
    }
}

if (! function_exists('guidingLocationGeoParams')) {
    /**
     * Geospatial search parameters from a request (viewport bounds, place types).
     *
     * @return array<string, mixed>
     */
    function guidingLocationGeoParams($request): array
    {
        if (! $request instanceof Request) {
            return [];
        }

        $params = [
            'bounds_ne_lat' => $request->get('bounds_ne_lat'),
            'bounds_ne_lng' => $request->get('bounds_ne_lng'),
            'bounds_sw_lat' => $request->get('bounds_sw_lat'),
            'bounds_sw_lng' => $request->get('bounds_sw_lng'),
            'country_short' => $request->get('country_short'),
            'place_id' => $request->get('place_id'),
        ];

        $placeTypes = $request->input('place_types');
        if (is_string($placeTypes) && $placeTypes !== '') {
            $decoded = json_decode($placeTypes, true);
            $params['place_types'] = is_array($decoded) ? $decoded : $placeTypes;
        } elseif (is_array($placeTypes)) {
            $params['place_types'] = $placeTypes;
        }

        return array_filter($params, fn ($v) => $v !== null && $v !== '');
    }
}

if (!function_exists('getLocationDetails')) {
    function getLocationDetails(string $searchString): ?array 
    {
        if (! config('location_search.google_rest_fallback', false)) {
            return null;
        }

        // First check in the locations table
        $location = Location::where(function($query) use ($searchString) {
            $query->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(translation, '$.city')) = ?", [$searchString])
                  ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(translation, '$.city')) LIKE ?", ['%' . $searchString . '%'])
                  ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(translation, '$.country')) = ?", [$searchString])
                  ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(translation, '$.country')) LIKE ?", ['%' . $searchString . '%'])
                  ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(translation, '$.region')) = ?", [$searchString])
                  ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(translation, '$.region')) LIKE ?", ['%' . $searchString . '%']);
        })
        ->select('city', 'country', 'region')
        ->first();

        if ($location) {
            if ($location->city || $location->country || $location->region) {
                return [
                    'city' => $location->city,
                    'country' => $location->country, 
                    'region' => $location->region
                ];
            }
        }

        try {
            $client = new Client();
            
            $placeId = null;
            // First try with regions (countries) if the search string is short (likely a country name)
            if (str_word_count($searchString) === 1) {
                $autocompleteResponse = $client->get('https://maps.googleapis.com/maps/api/place/autocomplete/json', [
                    'query' => [
                        'input' => $searchString,
                        'types' => '(regions)',  // This includes countries and administrative areas
                        'language' => 'en',
                        'region' => 'us',  // Force English results by using US region
                        'key' => config('services.google_maps.api_key')
                    ]
                ]);
                
                $autocompleteResult = json_decode($autocompleteResponse->getBody(), true);
                
                if ($autocompleteResult['status'] === 'OK' && !empty($autocompleteResult['predictions'])) {
                    // Process country result
                    $placeId = $autocompleteResult['predictions'][0]['place_id'];
                } else {
                    // If no country found, try cities
                    $autocompleteResponse = $client->get('https://maps.googleapis.com/maps/api/place/autocomplete/json', [
                        'query' => [
                            'input' => $searchString,
                            'types' => '(cities)',
                            'language' => 'en',
                            'region' => 'us',  // Force English results by using US region
                            'key' => config('services.google_maps.api_key')
                        ]
                    ]);
                    $autocompleteResult = json_decode($autocompleteResponse->getBody(), true);
                    
                    if ($autocompleteResult['status'] === 'OK' && !empty($autocompleteResult['predictions'])) {
                        $placeId = $autocompleteResult['predictions'][0]['place_id'];
                    }
                }
            } else {
                // First try with administrative areas for region searches
                $regionResponse = $client->get('https://maps.googleapis.com/maps/api/place/textsearch/json', [
                    'query' => [
                        'query' => $searchString,
                        'type' => 'administrative_area_level_1',
                        'language' => 'en',
                        'region' => 'us',  // Force English results by using US region
                        'key' => config('services.google_maps.api_key')
                    ]
                ]);
                
                $regionResult = json_decode($regionResponse->getBody(), true);
                
                if ($regionResult['status'] === 'OK' && !empty($regionResult['results'])) {
                    $placeId = $regionResult['results'][0]['place_id'];
                } else {
                    // Try with a text search for cities if region search fails
                    $searchResponse = $client->get('https://maps.googleapis.com/maps/api/place/textsearch/json', [
                        'query' => [
                            'query' => $searchString,
                            'type' => 'locality',  // Focus on localities/cities
                            'language' => 'en',
                            'region' => 'us',  // Force English results by using US region
                            'key' => config('services.google_maps.api_key')
                        ]
                    ]);
                    
                    $searchResult = json_decode($searchResponse->getBody(), true);

                    if ($searchResult['status'] === 'OK' && !empty($searchResult['results'])) {
                        $placeId = $searchResult['results'][0]['place_id'];
                    } else {
                        // Fallback to autocomplete if text search doesn't work
                        $autocompleteResponse = $client->get('https://maps.googleapis.com/maps/api/place/autocomplete/json', [
                            'query' => [
                                'input' => $searchString,
                                'types' => '(cities)',
                                'language' => 'en',
                                'region' => 'us',  // Force English results by using US region
                                'key' => config('services.google_maps.api_key')
                            ]
                        ]);
                        $autocompleteResult = json_decode($autocompleteResponse->getBody(), true);

                        if ($autocompleteResult['status'] === 'OK' && !empty($autocompleteResult['predictions'])) {
                            $placeId = $autocompleteResult['predictions'][0]['place_id'];
                        }
                    }
                }
            }

            if (isset($placeId)) {
                $detailsResponse = $client->get('https://maps.googleapis.com/maps/api/place/details/json', [
                    'query' => [
                        'place_id' => $placeId,
                        'fields' => 'address_component',  // Removed invalid field
                        'language' => 'en',
                        'region' => 'us',  // Force English results by using US region
                        'key' => config('services.google_maps.api_key')
                    ]
                ]);
                
                $detailsResult = json_decode($detailsResponse->getBody(), true);
                
                if ($detailsResult['status'] === 'OK') {
                    $components = $detailsResult['result']['address_components'];
                    $location = [
                        'city' => null,
                        'country' => null,
                        'region' => null,
                        'original' => $searchString,
                        'language' => null
                    ];

                    foreach ($components as $component) {
                        if (in_array('locality', $component['types'])) {
                            $location['city'] = $component['long_name'];
                        }
                        if (in_array('administrative_area_level_1', $component['types'])) {
                            $location['region'] = $component['long_name'];
                            $location['language'] = $component['short_name'];
                        }
                        if (in_array('country', $component['types'])) {
                            $location['country'] = $component['long_name'];
                            if (!$location['language']) {
                                $location['language'] = $component['short_name'];
                            }
                        }
                    }
                    
                    if ($location['city'] || $location['country']) {
                        // Save to locations table
                        $translation = [
                            'city' => [],
                            'country' => [],
                            'region' => []
                        ];

                        if ($location['city'] && $searchString !== $location['city']) {
                            $translation['city'][$searchString] = $location['language'];
                        }
                        if ($location['country'] && $searchString !== $location['country']) {
                            $translation['country'][$searchString] = $location['language'];
                        }
                        if ($location['region'] && $searchString !== $location['region']) {
                            $translation['region'][$searchString] = $location['language'];
                        }

                        if (!empty($translation['city']) || !empty($translation['country'])) {
                            Location::updateOrCreate(
                                [
                                    'city' => $location['city'],
                                    'country' => $location['country'],
                                    'region' => $location['region']
                                ],
                                [
                                    'translation' => $translation
                                ]
                            );
                        }

                        return [
                            'city' => $location['city'],
                            'country' => $location['country'],
                            'region' => $location['region']
                        ];
                    }
                }
            }
        } catch (Exception $e) {
            Log::error('Google Places API Error: ' . $e->getMessage());
        }

        return null;
    }
}

if (! function_exists('listing_place_label')) {
    /**
     * Join unique non-empty place parts for product headers.
     * Pass city-or-location first (tours: city ?: location), then region, then country.
     *
     * @param  list<string|null>  $parts
     */
    function listing_place_label(array $parts): string
    {
        $labels = [];
        $seen = [];

        foreach ($parts as $part) {
            $value = trim((string) $part);
            if ($value === '') {
                continue;
            }

            $key = mb_strtolower($value, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $labels[] = $value;
        }

        return implode(', ', $labels);
    }
}

if (! function_exists('listing_search_action')) {
    /**
     * Header location-search catalog: guidings stays on tours, offers stays on offers.
     */
    function listing_search_action(?string $override = null): string
    {
        if (is_string($override) && $override !== '') {
            return $override;
        }

        $request = request();

        if ($request->routeIs('guidings.*') || $request->is('guidings*')) {
            return route('guidings.index');
        }

        if (
            $request->routeIs('vacations.*', 'trips.show')
            || $request->is('vacations*', 'trips*', 'vacations-v2*')
        ) {
            return route('vacations.index');
        }

        return route('offers.index');
    }
}