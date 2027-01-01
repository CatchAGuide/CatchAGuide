<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'gemini' => [
        'key' => env('GOOGLE_GEMINI_API_KEY'),
        'model' => env('GOOGLE_GEMINI_MODEL', 'gemini-pro'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/models'),
    ],

    'google_tag_manager' => [
        // Loads GA4 and Microsoft Clarity for both domains; see layouts/partials/tag-manager-head.
        'container_id' => env('GTM_CONTAINER_ID', ''),
    ],

    /*
    | IndexNow (Bing, Yandex, Seznam, Naver): pings changed sitemap URLs so Bing recrawls them
    | within minutes. Bing's index also feeds Copilot and part of ChatGPT search. Free; the key is
    | our own verification token (8-128 chars of a-z, A-Z, 0-9, -), served at /{key_file} on both
    | domains. Leave INDEXNOW_ENABLED off outside production, or local runs would report dev URLs.
    */
    'indexnow' => [
        'enabled' => (bool) env('INDEXNOW_ENABLED', false) && filled(env('INDEXNOW_KEY')),
        'key' => (string) env('INDEXNOW_KEY', ''),
        'key_file' => 'indexnow-key.txt',
        'endpoint' => env('INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow'),
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
        'map_id' => env('GOOGLE_MAPS_MAP_ID', 'DEMO_MAP_ID'),
    ],

    /*
    | Leaflet raster tiles (product + listing UI). Places Autocomplete still uses google_maps.
    | Default is OSM PNG tiles (no API key). CARTO Voyager is watermarked without a key;
    | vector styles (OpenFreeMap) need MapLibre and break pin stacking / feel slower.
    */
    'maps' => [
        'engine' => env('MAPS_ENGINE', 'leaflet'),
        'tile_url' => env('MAPS_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MAPS_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'),
        'default_center' => [
            'lat' => (float) env('MAPS_DEFAULT_LAT', 51.165691),
            'lng' => (float) env('MAPS_DEFAULT_LNG', 10.451526),
        ],
        'default_zoom' => (int) env('MAPS_DEFAULT_ZOOM', 5),
        'landmarks' => [
            'enabled' => env('MAPS_LANDMARKS_ENABLED', false),
            'min_zoom' => (int) env('MAPS_LANDMARKS_MIN_ZOOM', 10),
            'max_features' => (int) env('MAPS_LANDMARKS_MAX', 30),
            'cache_ttl' => (int) env('MAPS_LANDMARKS_CACHE_TTL', 3600),
            'timeout' => (int) env('MAPS_LANDMARKS_TIMEOUT', 8),
            'overpass_url' => env('MAPS_OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
        ],
    ],

    'translation' => [
        'driver' => env('TRANSLATION_SERVICE', 'gemini'), // Options: 'gemini' or 'google'

        // Automatically queue a translation job when a Trip/Camp/RentalBoat/SpecialOffer/
        // Accommodation/Guiding/Vacation is created or updated. The queued job always uses the
        // free Google engine (see FishingCopyGoogleTranslator) and skips the API call entirely
        // when the listing's translatable content hash hasn't changed, so this is safe to leave
        // on. Set to false to disable during a bulk import/backfill.
        'auto_translate' => env('TRANSLATION_AUTO_TRANSLATE', true),

        // Per-listing debounce: at most one queued translation job per listing per this many
        // seconds, no matter how many times it's saved in that window. Protects the job queue
        // and the free (unofficial, scraping-based) Google Translate engine from being flooded
        // by a burst of rapid saves on the same listing — an autosave flurry, or someone
        // hammering an edit form. Set to 0 to disable (dispatch on every save).
        'dispatch_cooldown_seconds' => env('TRANSLATION_DISPATCH_COOLDOWN', 120),

        // Live translate() calls during one web request. A cold page used to make dozens of
        // calls to the free Google endpoint at up to 10s each, so Googlebot saw 15–50s responses
        // and 5xx timeouts. Past this budget a string renders untranslated once and
        // TranslateStringJob fills its cache in the background. Console commands and queued
        // jobs are not limited.
        'live_budget' => [
            'max_calls' => (int) env('TRANSLATION_LIVE_MAX_CALLS', 3),
            'max_ms' => (int) env('TRANSLATION_LIVE_MAX_MS', 2000),
            'timeout' => (int) env('TRANSLATION_LIVE_TIMEOUT', 3),
            'connect_timeout' => (int) env('TRANSLATION_LIVE_CONNECT_TIMEOUT', 2),
        ],
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY', ''),
    ],

];
