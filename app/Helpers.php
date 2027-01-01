<?php
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

use App\Models\Faq;
use App\Models\EmailLog;
use App\Jobs\TranslateStringJob;
use App\Services\Translation\GuidingTranslationService;
use App\Services\Translation\FreeGoogleTranslateClient;
use App\Services\Translation\LiveTranslationBudget;
use App\Services\Translation\TranslationCircuitBreaker;
use App\Services\Media\ListingGalleryImageProcessor;
use App\Support\HtmlSanitizer;
use App\Models\User;
use App\Helpers\TargetHelper;

if (! function_exists('translation_has_supplementary_chars')) {
    /**
     * True when $string contains a character outside the Basic Multilingual Plane
     * (emoji such as 👍 / 🎣). The free Google Translate token treats those as
     * three-byte characters, so the request is rejected and the original text
     * is what gets cached.
     */
    function translation_has_supplementary_chars(string $string): bool
    {
        return preg_match('/[\x{10000}-\x{10FFFF}]/u', $string) === 1;
    }
}

if (! function_exists('translation_api_text')) {
    /**
     * Text actually sent to Google Translate. Supplementary-plane symbols are
     * removed (and reattached by translate()) so the request token stays valid.
     */
    function translation_api_text(string $string): string
    {
        $stripped = preg_replace('/[\x{10000}-\x{10FFFF}\x{FE0F}\x{FE0E}\x{200D}]/u', '', $string);
        $stripped = preg_replace('/[ \t]{2,}/u', ' ', (string) $stripped);

        return trim((string) $stripped);
    }
}

if (! function_exists('translation_preserved_symbols')) {
    function translation_preserved_symbols(string $string): string
    {
        preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $string, $matches);

        return implode('', $matches[0] ?? []);
    }
}

if (! function_exists('translation_cache_key')) {
    /**
     * Shared with the translations:warm command so it checks/primes exactly the
     * key translate() will look up — any drift here would make warming a no-op.
     *
     * Strings with supplementary-plane characters use a v2 key. The previous
     * key cached the untranslated original after Google rejected the token.
     */
    function translation_cache_key(string $string, string $locale): string
    {
        $prefix = translation_has_supplementary_chars($string) ? 'translation_v2_' : 'translation_';

        return $prefix.$locale.'_'.md5($string);
    }
}

if (! function_exists('translate')) {
    /**
     * Live-translates $string via Google Translate's free endpoint, cached forever on success.
     *
     * A page can call this dozens of times (one per card/field), and each cache miss is a live
     * ~10s HTTP call — with no guard, a single degraded/rate-limited window turns into a full
     * page timeout instead of one fast fallback. TranslationCircuitBreaker trips after repeated
     * failures and skips live calls for a cooldown period, returning the original string instead.
     * In a web request LiveTranslationBudget also caps the live calls per request; strings past
     * the cap render untranslated once and are translated in the background by TranslateStringJob.
     */
    function translate($string, $language = '')
    {
        if ($string === null || trim($string) === '') {
            return $string ?? '';
        }

        $currentLocale = ($language != '' || $language != null) ? $language : app()->getLocale();
        $cacheKey = translation_cache_key($string, $currentLocale);

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $apiText = translation_api_text((string) $string);
        if ($apiText === '') {
            return $string;
        }

        $preservedSymbols = translation_preserved_symbols((string) $string);

        if (TranslationCircuitBreaker::isOpen()) {
            return $string;
        }

        // Past the per-request budget the page renders the original once and the cache is
        // filled in the background, so a cold page never waits on dozens of live calls.
        $budget = app(LiveTranslationBudget::class);
        if ($budget->isEnforced() && TranslateStringJob::isQueued((string) $string, $currentLocale)) {
            return $string;
        }
        if (! $budget->allowsLiveCall()) {
            TranslateStringJob::dispatchOnce((string) $string, $currentLocale);

            return $string;
        }

        $startedAt = microtime(true);
        try {
            $translate = app(FreeGoogleTranslateClient::class)->translate($apiText, $currentLocale, $budget->httpOptions());
            $budget->record((microtime(true) - $startedAt) * 1000);

            if (strpos($translate, 'Führungen')) {
                $translate = str_replace('Führungen', 'Angelguidings', $translate);
            }

            if (strpos($translate, 'Führung')) {
                $translate = str_replace('Führung', 'guiding', $translate);
            }

            $result = ucfirst((string) $translate);
            if ($preservedSymbols !== '') {
                $result = rtrim($result).' '.$preservedSymbols;
            }

            Cache::forever($cacheKey, $result);
            TranslationCircuitBreaker::recordSuccess();

            return $result;
        } catch (Throwable $e) {
            $budget->record((microtime(true) - $startedAt) * 1000);
            Log::error('Translation failed: ' . $e->getMessage(), [
                'string' => $string,
                'locale' => $currentLocale
            ]);
            TranslationCircuitBreaker::recordFailure();

            // Cache the fallback briefly (not forever) so a single bad string doesn't retry on
            // every request, but still gets picked up again once the endpoint recovers.
            Cache::put($cacheKey, $string, now()->addHour());

            return $string;
        }
    }
}

if (! function_exists('translated_catalog_label')) {
    /**
     * Display label for listing/attachment chips.
     *
     * Rows resolved from locale-aware master data (Target, Method, Facility, …)
     * already expose the correct name for the current locale — do not send those
     * through translate(). Custom host-entered strings use translate() so they
     * share the forever cache used on guidings, trips, and other pages.
     *
     * @param  mixed  $item  string|{id?: mixed, name?: mixed, value?: mixed}
     */
    function translated_catalog_label(mixed $item): string
    {
        if (is_array($item)) {
            $id = $item['id'] ?? null;
            $name = trim((string) ($item['name'] ?? ''));
            $value = trim((string) ($item['value'] ?? ''));
            $label = $name !== '' ? $name : $value;

            if ($label === '') {
                return '';
            }

            $nameEn = trim((string) ($item['name_en'] ?? ''));
            $locale = app()->getLocale();

            if ($locale === 'en' && $nameEn !== '') {
                return html_entity_decode($nameEn, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            // Table-backed German `name` is already correct on de. On en, missing
            // name_en must still go through translate() — an id alone is not enough.
            if ($locale !== 'en' && $id !== null && $id !== '' && $name !== '') {
                return html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            return html_entity_decode(translate($label), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $label = trim((string) $item);

        if ($label === '' || is_numeric($label)) {
            return $label;
        }

        return html_entity_decode(translate($label), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (! function_exists('translated_guiding_note')) {
    /**
     * Guest note on a guiding list row (requirements, other information, recommendations).
     *
     * A stored translation already replaced `value` and must be shown as saved.
     * Otherwise the note is translated when its own wording is the other language,
     * including tours saved as German whose notes were written in English.
     * Notes already in the page language stay as the guide wrote them.
     *
     * @param  object  $guiding  Guiding (uses language)
     * @param  mixed  $row  {value?: mixed, source_value?: mixed}
     */
    function translated_guiding_note(object $guiding, mixed $row): string
    {
        $value = trim((string) (is_array($row) ? ($row['value'] ?? '') : ''));
        if ($value === '') {
            return '';
        }

        $source = trim((string) (is_array($row) ? ($row['source_value'] ?? $value) : $value));
        if ($value !== $source) {
            return $value;
        }

        $locale = app()->getLocale();
        $origin = strtolower((string) ($guiding->language ?? ''));
        $textLanguage = app(GuidingTranslationService::class)->languageOfText($value);
        $from = $textLanguage ?? ($origin !== '' ? $origin : null);

        if ($from === null || $from === $locale) {
            return $value;
        }

        $translated = translate($value, $locale);
        if ($translated === $value) {
            // A blocked translator caches the source text. Drop that so the next
            // view can try again instead of keeping the other language for an hour.
            Cache::forget(translation_cache_key($value, $locale));

            return $value;
        }

        return html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (! function_exists('translateVacationField')) {
    /**
     * Get translated field from vacation data with fallback to original
     * @param object $translatedVacation - The translated vacation object from controller
     * @param object $originalVacation - The original vacation model
     * @param string $field - The field name to get
     * @return string|array
     */
    function translateVacationField($translatedVacation, $originalVacation, string $field)
    {
        // Try to get from translated data first
        if (isset($translatedVacation->$field) && !empty($translatedVacation->$field)) {
            $value = $translatedVacation->$field;
        } else {
            // Fallback to original
            $value = $originalVacation->$field;
        }
        
        // Handle JSON arrays
        if (is_string($value) && (strpos($value, '[') === 0 || strpos($value, '{') === 0)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        
        return $value ?? '';
    }
}

if (! function_exists('formatVacationArray')) {
    /**
     * Format array values for display (e.g., target fish, travel times)
     * @param array|string $value
     * @return string
     */
    function formatVacationArray($value): string
    {
        if (is_array($value)) {
            return implode(', ', $value);
        }
        
        if (is_string($value) && (strpos($value, '[') === 0 || strpos($value, '{') === 0)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return implode(', ', $decoded);
            }
        }
        
        return (string) $value;
    }
}

if (! function_exists('get_link')) {
    function get_link($model)
    {
        $links = app('guiding')->getImagesUrl($model);
        $offset = 0;
        $link = null;
        foreach($links as $key => $image_link){
            if($offset == 0){
                $link = $image_link;
            }
        $offset++;
        }

        return $link;
    }
}

if (! function_exists('align_listing_thumbnail_path')) {
    /**
     * Rematch thumbnail_path to a gallery entry by exact path or basename.
     *
     * @param  array<int, string>|null  $galleryImages
     */
    function align_listing_thumbnail_path(?string $thumbnailPath, ?array $galleryImages): ?string
    {
        $galleryImages = is_array($galleryImages) ? $galleryImages : [];
        $aligned = app(ListingGalleryImageProcessor::class)
            ->alignThumbnailWithGallery($thumbnailPath, $galleryImages);

        return $aligned !== '' ? $aligned : null;
    }
}

if (! function_exists('get_featured_image_link')) {
    function get_featured_image_link($model)
    {
        $gallery = $model->gallery_images ?? $model->gallery ?? [];
        if (is_string($gallery)) {
            $gallery = json_decode($gallery, true) ?: [];
        }
        if (! is_array($gallery)) {
            $gallery = [];
        }

        $thumbnailPath = align_listing_thumbnail_path($model->thumbnail_path ?? null, $gallery);

        if ($thumbnailPath && media_path_usable($thumbnailPath)) {
            return media_url($thumbnailPath);
        }

        return media_url(null);
    }
}

if (! function_exists('get_galleries_image_link')) {
    function get_galleries_image_link($model, $type = 0)
    {   
        $links = [];
        $uniqueUrls = []; // Track unique URLs to prevent duplicates

        // Get gallery images based on type
        if($type == 0){
            $galleries = $model->gallery_images;
            if (is_string($galleries)) {
                $galleries = json_decode($galleries, true);
            }
            if (!is_array($galleries)) {
                $galleries = [];
            }
        }else{
            $galleries = $model->gallery;
            if (is_string($galleries)) {
                $galleries = json_decode($galleries, true);
            }
            if (!is_array($galleries)) {
                $galleries = [];
            }
        }

        $thumbnailPath = align_listing_thumbnail_path($model->thumbnail_path ?? null, $galleries);

        if ($thumbnailPath && media_path_usable($thumbnailPath)) {
            $thumbnailUrl = media_url($thumbnailPath);
            $links[] = $thumbnailUrl;
            $uniqueUrls[] = $thumbnailUrl;
        }

        if (is_array($galleries) && count($galleries)) {
            foreach ($galleries as $url) {
                if (! empty($url) && media_path_usable($url)) {
                    $galleryUrl = media_url($url);
                    if (! in_array($galleryUrl, $uniqueUrls, true)) {
                        $links[] = $galleryUrl;
                        $uniqueUrls[] = $galleryUrl;
                    }
                }
            }
        }

        if (count($links) === 0) {
            $links[] = media_url(null);
        }

        return $links;
    }
}

if (! function_exists('file_exists_cached')) {
    function file_exists_cached($path)
    {
        if (function_exists('media_path_usable') && media_path_usable($path)) {
            return true;
        }

        // Skip file checks in staging/production for performance, but keep in development
        if (app()->environment(['staging', 'production'])) {
            // In production, assume files exist (faster) but cache negative results
            $cacheKey = 'file_missing_' . md5($path);
            
            // If we've previously confirmed this file is missing, return false
            if (Cache::has($cacheKey)) {
                return false;
            }
            
            // Otherwise assume it exists (optimistic approach)
            return true;
        }
        
        // In development, do the actual file check with caching
        $cacheKey = 'file_exists_' . md5($path);
        
        return Cache::remember($cacheKey, 3600, function() use ($path) {
            return file_exists(public_path($path));
        });
    }
}

if (! function_exists('get_thread_excerpt')) {
    function get_thread_excerpt($model)
    {   

        $desc = $model->excerpt;

        $excerpt = strip_tags(substr($desc, 0, 100));

        $excerpt = rtrim($excerpt, ", \t\n\r\0\x0B");

        return $excerpt;
    }
}


if (! function_exists('clean_html')) {
    /**
     * Sanitize rich HTML for safe {!! !!} output (guides, FAQs, CMS content).
     */
    function clean_html(?string $html): string
    {
        return HtmlSanitizer::clean($html);
    }
}

if (! function_exists('get_faqs_by_page')) {
    function get_faqs_by_page($page)
    {

        $frequentlyAskedQuestions = Faq::where('page','=',$page)->where('language','=',app()->getLocale())->get();

        return $frequentlyAskedQuestions;
    }
}

if (! function_exists('web_guide_user')) {
    /**
     * Authenticated front-end user (guides/customers), never admin Employee.
     */
    function web_guide_user(): ?User
    {
        $user = auth('web')->user();

        return $user instanceof User ? $user : null;
    }
}

if (!function_exists('targets')) {
    function targets()
    {
        return new TargetHelper();
    }
}

if (!function_exists('getRatingLabel')) {
    function getRatingLabel($score)
    {
        if ($score >= 9) return __('guidings.Excellent');
        if ($score >= 8) return __('guidings.Very_Good');
        if ($score >= 7) return __('guidings.Good');
        if ($score >= 6) return __('guidings.Satisfactory');
        if ($score >= 5) return __('guidings.Sufficient');
        if ($score >= 4) return __('guidings.Poor');
        if ($score >= 3) return __('guidings.Insufficient');
        if ($score >= 2) return __('guidings.Very_Poor');
        if ($score >= 1) return __('guidings.Bad');
        return __('guidings.Not_Rated');
    }
}

if (!function_exists('CheckEmailLog')) {
    function CheckEmailLog($type, $target, $email)
    {
        $existingEmail = EmailLog::where('email', $email)
            ->where('type', $type)
            ->where('target', $target)
            ->where('created_at', '>=', now()->subHours(24)) // Adjust time window as needed
            ->first();
            
        if ($existingEmail) {
            Log::info("Duplicate email prevented: {$type} to {$email} for target {$target}");
            return true; // Exit without sending the email
        }

        return false;
    }
}

if (!function_exists('decode_if_json')) {
    function decode_if_json($value)
    {
        if (is_string($value) && (strpos($value, '[') === 0 || strpos($value, '{') === 0)) {
            return json_decode($value, true) ?? $value;
        }
        return $value ?? [];
    }
}

if (!function_exists('getUserField')) {
    function getUserField($user, $booking, $guestField, $infoField) {
        if ($booking->is_guest) {
            return $user->$guestField ?? '';
        }
        return $user->information && $user->information->$infoField ? $user->information->$infoField : '';
    }
}

if (!function_exists('getLanguagesWithFlags')) {
    function getLanguagesWithFlags(string $languagesString): array
    {
        $languages = explode(',', $languagesString);
        $parsedLanguages = [];
        
        $languageMap = [
            'Deutsch' => 'de',
            'German' => 'de',
            'Englisch' => 'gb',
            'English' => 'gb',
            'Spanisch' => 'es',
            'Spanish' => 'es',
            'Französisch' => 'fr',
            'French' => 'fr',
            'Italienisch' => 'it',
            'Italian' => 'it',
            'Niederländisch' => 'nl',
            'Dutch' => 'nl',
            'Dänisch' => 'dk',
            'Danish' => 'dk',
            'Schwedisch' => 'se',
            'Swedish' => 'se',
            'Norwegisch' => 'no',
            'Norwegian' => 'no',
            'Finnisch' => 'fi',
            'Finnish' => 'fi',
            'Polnisch' => 'pl',
            'Polish' => 'pl',
            'Tschechisch' => 'cz',
            'Czech' => 'cz',
            'Ungarisch' => 'hu',
            'Hungarian' => 'hu',
            'Slowakisch' => 'sk',
            'Slovak' => 'sk',
            'Slowenisch' => 'si',
            'Slovenian' => 'si',
            'Kroatisch' => 'hr',
            'Croatian' => 'hr',
            'Serbisch' => 'rs',
            'Serbian' => 'rs',
            'Bosnisch' => 'ba',
            'Bosnian' => 'ba',
            'Montenegrinisch' => 'me',
            'Montenegrin' => 'me',
            'Albanisch' => 'al',
            'Albanian' => 'al',
            'Griechisch' => 'gr',
            'Greek' => 'gr',
            'Türkisch' => 'tr',
            'Turkish' => 'tr',
            'Bulgarisch' => 'bg',
            'Bulgarian' => 'bg',
            'Rumänisch' => 'ro',
            'Romanian' => 'ro',
            'Moldauisch' => 'md',
            'Moldovan' => 'md',
            'Ukrainisch' => 'ua',
            'Ukrainian' => 'ua',
            'Weißrussisch' => 'by',
            'Belarusian' => 'by',
            'Russisch' => 'ru',
            'Russian' => 'ru',
            'Estnisch' => 'ee',
            'Estonian' => 'ee',
            'Lettisch' => 'lv',
            'Latvian' => 'lv',
            'Litauisch' => 'lt',
            'Lithuanian' => 'lt',
            'Portugiesisch' => 'pt',
            'Portuguese' => 'pt',
            'Isländisch' => 'is',
            'Icelandic' => 'is',
            'Färöisch' => 'fo',
            'Faroese' => 'fo',
            'Grönländisch' => 'gl',
            'Greenlandic' => 'gl',
            'Malta' => 'mt',
            'Maltese' => 'mt',
            'Zypriotisch' => 'cy',
            'Cypriot' => 'cy'
        ];
        
        foreach ($languages as $language) {
            $trimmedLang = trim($language);
            $flagCode = $languageMap[$trimmedLang] ?? null;
            
            $parsedLanguages[] = [
                'name' => $trimmedLang,
                'flag_code' => $flagCode,
                'has_flag' => $flagCode !== null
            ];
        }
        
        return $parsedLanguages;
    }
}
