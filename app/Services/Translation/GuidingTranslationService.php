<?php

namespace App\Services\Translation;

use App\Models\Guiding;
use App\Models\Language;
use App\Services\Translation\Support\FishingCopyGoogleTranslator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Throwable;

class GuidingTranslationService
{
    /** Id-keyed list fields whose free-text values are translated row by row. */
    private const LIST_TEXT_FIELDS = ['requirements', 'recommendations', 'other_information'];

    private const DE_SOURCE_WORDS = [
        'und', 'oder', 'für', 'mit', 'auf', 'dem', 'der', 'die', 'das', 'den', 'des',
        'ein', 'eine', 'einer', 'einem', 'einen', 'ist', 'sind', 'wird', 'werden',
        'angeln', 'angel', 'stunde', 'stunden', 'ganztägig', 'halbtägig', 'tour',
        'raubfisch', 'raubfische', 'hecht', 'zander', 'barsch', 'wels', 'boot',
        'gewässer', 'see', 'fluss', 'küste', 'inklusive', 'exklusive', 'personen',
        'führung', 'führungen', 'angelguide', 'angelguiding', 'vom', 'zum', 'zur',
        'über', 'nach', 'auch', 'sowie', 'zwischen', 'während', 'bereits',
    ];

    private const EN_SOURCE_WORDS = [
        'the', 'and', 'or', 'for', 'with', 'from', 'this', 'that', 'you', 'your',
        'will', 'are', 'is', 'be', 'on', 'in', 'at', 'to', 'of', 'a', 'an',
        'fishing', 'trip', 'tour', 'tours', 'hour', 'hours', 'boat', 'guide',
        'guiding', 'catch', 'target', 'targets', 'include', 'includes', 'experience',
        'family', 'shared', 'private', 'half', 'full', 'day', 'offshore', 'inshore',
        'coast', 'lake', 'river', 'sea', 'big', 'game', 'predator', 'bottom',
    ];

    /** Characters of title + description sent to Google for source-language detection. */
    private const DETECTION_SAMPLE_LENGTH = 500;

    private FishingCopyGoogleTranslator $translator;

    public function __construct(?FishingCopyGoogleTranslator $translator = null)
    {
        $this->translator = $translator ?? new FishingCopyGoogleTranslator();
    }

    /**
     * Check guidings.language against the content and fix it when Google detects another
     * language. The column defaults to "de" and the EN/DE heuristics can't see any other
     * language, so a tour written in Dutch was stored as "de": catchaguide.de served the Dutch
     * original as if it were German, and the English translation was made from the wrong
     * source. Detection is cached per content version, so a save that didn't change the title
     * or description costs no request.
     *
     * @return bool True when the source language was changed
     */
    public function correctSourceLanguage(Guiding $guiding): bool
    {
        $sample = $this->detectionSample($guiding);
        if ($sample === '') {
            return false;
        }

        $detected = Cache::rememberForever(
            $this->detectionCacheKey($guiding, $sample),
            fn () => $this->translator->detectLanguage($sample)
        );

        if ($detected === null || $detected === strtolower((string) $guiding->language)) {
            return false;
        }

        Log::info('Guiding source language corrected', [
            'guiding_id' => $guiding->id,
            'from' => $guiding->language,
            'to' => $detected,
        ]);

        $this->changeSourceLanguage($guiding, $detected, quietly: true);

        return true;
    }

    /**
     * Set guidings.language and mark every stored translation stale, since each was made from
     * the old source language; the next TranslateListingJob run redoes them. The choice is
     * also pinned for the current content, so correctSourceLanguage() leaves an admin's pick
     * alone until the text changes.
     */
    public function changeSourceLanguage(Guiding $guiding, string $language, bool $quietly = false): void
    {
        $language = strtolower($language);

        Language::where('source_id', $guiding->id)
            ->where('type', 'guidings')
            ->update(['content' => null]);

        $guiding->language = $language;
        $quietly ? $guiding->saveQuietly() : $guiding->save();

        $sample = $this->detectionSample($guiding);
        if ($sample !== '') {
            Cache::forever($this->detectionCacheKey($guiding, $sample), $language);
        }

        foreach (['en', 'de', 'es', 'fr', 'it', 'nl'] as $code) {
            Cache::forget('guiding_translation_'.$guiding->id.'_'.$code);
        }
    }

    private function detectionSample(Guiding $guiding): string
    {
        $text = strip_tags($guiding->getRawOriginal('title').' '.$guiding->getRawOriginal('description'));
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text)) ?? $text);

        return mb_substr($text, 0, self::DETECTION_SAMPLE_LENGTH);
    }

    private function detectionCacheKey(Guiding $guiding, string $sample): string
    {
        return 'guiding_source_language_'.$guiding->id.'_'.md5($sample);
    }

    /**
     * EN/DE guess for a single note. Null when the text has no clear signal.
     * Short English notes ("the", "will", "guide") count; a lone marker does not.
     */
    public function languageOfText(string $text): ?string
    {
        $text = mb_strtolower(strip_tags($text));
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? $text;
        if ($text === '') {
            return null;
        }

        if (preg_match('/[äöüß]/u', $text)) {
            return 'de';
        }

        $tokens = preg_split('/[^a-z]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokenCounts = array_count_values($tokens);
        $de = 0;
        $en = 0;
        foreach (self::DE_SOURCE_WORDS as $word) {
            $de += $tokenCounts[$word] ?? 0;
        }
        foreach (self::EN_SOURCE_WORDS as $word) {
            $en += $tokenCounts[$word] ?? 0;
        }

        if ($en >= 2 && $de === 0) {
            return 'en';
        }
        if ($de >= 2 && $en === 0) {
            return 'de';
        }
        if ($en === 0 || $de === 0 || abs($en - $de) < 2) {
            return null;
        }

        return $en > $de ? 'en' : 'de';
    }

    /**
     * Detect source language from guiding main content (heuristic EN/DE).
     * Returns null when uncertain — never forces "de" on failure.
     *
     * @return array{language: ?string, confidence: string, reason: string}
     */
    public function detectSourceLanguageFromContent(Guiding $guiding): array
    {
        $parts = array_filter([
            $guiding->title,
            $guiding->description,
            $guiding->additional_information,
            $guiding->meeting_point,
            $guiding->desc_course_of_action,
            $guiding->desc_meeting_point,
            $guiding->desc_starting_time,
            $guiding->desc_tour_unique,
        ], fn ($v) => is_string($v) && trim($v) !== '');

        if (empty($parts)) {
            return [
                'language' => null,
                'confidence' => 'none',
                'reason' => 'no text fields',
            ];
        }

        $text = mb_strtolower(strip_tags(implode(' ', $parts)));
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        $deScore = 0;
        $enScore = 0;
        $reasons = [];

        if (preg_match_all('/[äöüß]/u', $text, $m)) {
            $umlautHits = count($m[0]);
            $deScore += $umlautHits * 3;
            $reasons[] = "umlauts={$umlautHits}";
        }

        $tokens = preg_split('/[^a-zäöüß]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokenCounts = array_count_values($tokens);

        $deWordHits = 0;
        foreach (self::DE_SOURCE_WORDS as $word) {
            if (isset($tokenCounts[$word])) {
                $deWordHits += $tokenCounts[$word];
            }
        }
        $enWordHits = 0;
        foreach (self::EN_SOURCE_WORDS as $word) {
            if (isset($tokenCounts[$word])) {
                $enWordHits += $tokenCounts[$word];
            }
        }

        $deScore += $deWordHits;
        $enScore += $enWordHits;
        $reasons[] = "de_words={$deWordHits}";
        $reasons[] = "en_words={$enWordHits}";

        $title = mb_strtolower((string) $guiding->title);
        $titleHasUmlaut = (bool) preg_match('/[äöüß]/u', $title);
        $titleLooksEn = ! $titleHasUmlaut && (bool) preg_match(
            '/\b(fishing|trip|tour|tours|boat|hour|hours|predator|marlin|tuna|bass)\b/u',
            $title
        );
        $titleLooksDe = $titleHasUmlaut || (bool) preg_match(
            '/\b(angeln|angel|raubfisch|stunde|stunden|tour|hecht|zander|barsch)\b/u',
            $title
        );

        if ($titleLooksEn) {
            $enScore += 8;
            $reasons[] = 'title~en';
        }
        if ($titleLooksDe) {
            $deScore += 8;
            $reasons[] = 'title~de';
        }

        if ($deScore === 0 && $enScore === 0) {
            return [
                'language' => null,
                'confidence' => 'none',
                'reason' => 'no language signals',
            ];
        }

        $diff = abs($enScore - $deScore);
        $total = max(1, $enScore + $deScore);
        $margin = $diff / $total;

        if ($diff < 3 || $margin < 0.15) {
            return [
                'language' => null,
                'confidence' => 'low',
                'reason' => 'tied '.$enScore.':'.$deScore.' ('.implode(', ', $reasons).')',
            ];
        }

        $language = $enScore > $deScore ? 'en' : 'de';
        $confidence = $margin >= 0.4 || $diff >= 10 ? 'high' : 'medium';

        return [
            'language' => $language,
            'confidence' => $confidence,
            'reason' => "{$enScore}:{$deScore} (".implode(', ', $reasons).')',
        ];
    }

    /**
     * Detect the source language of guiding content (EN/DE heuristic).
     * Falls back to current language, then "de", only when heuristic is uncertain.
     */
    public function detectGuidingLanguage(Guiding $guiding): string
    {
        $result = $this->detectSourceLanguageFromContent($guiding);
        if ($result['language']) {
            return $result['language'];
        }

        $current = strtolower((string) ($guiding->language ?? ''));
        if (in_array($current, ['en', 'de'], true)) {
            return $current;
        }

        return 'de';
    }

    /**
     * Translate guiding content to target language
     */
    public function translateGuiding(Guiding $guiding, string $targetLanguage, ?string $engine = null): bool
    {
        try {
            $fromLanguage = $guiding->language ?? 'de';

            if ($fromLanguage === $targetLanguage) {
                return true; // No translation needed
            }

            // Prepare translatable fields
            $translatableFields = $this->getTranslatableFields($guiding);

            if (empty($translatableFields)) {
                return true; // Nothing to translate
            }

            // Use Google Translate for batch translation
            $translatedFields = $this->batchTranslateWithGoogle(
                $translatableFields,
                $targetLanguage,
                $fromLanguage,
                $engine
            );

            // Store the translation
            $this->storeTranslation($guiding, $targetLanguage, $translatedFields);

            return true;
        } catch (Exception $e) {
            Log::error('Guiding translation failed', [
                'guiding_id' => $guiding->id,
                'target_language' => $targetLanguage,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get translatable fields from guiding
     */
    private function getTranslatableFields(Guiding $guiding): array
    {
        $fields = [];

        // Main content fields
        if ($guiding->title) {
            $fields['title'] = $guiding->title;
        }
        if ($guiding->description) {
            $fields['description'] = $guiding->description;
        }
        if ($guiding->additional_information) {
            $fields['additional_information'] = $guiding->additional_information;
        }
        if ($guiding->meeting_point) {
            $fields['meeting_point'] = $guiding->meeting_point;
        }

        // Description fields
        if ($guiding->desc_course_of_action) {
            $fields['desc_course_of_action'] = $guiding->desc_course_of_action;
        }
        if ($guiding->desc_meeting_point) {
            $fields['desc_meeting_point'] = $guiding->desc_meeting_point;
        }
        if ($guiding->desc_starting_time) {
            $fields['desc_starting_time'] = $guiding->desc_starting_time;
        }
        if ($guiding->desc_tour_unique) {
            $fields['desc_tour_unique'] = $guiding->desc_tour_unique;
        }

        // JSON fields that might contain translatable text. Read the raw
        // column value (not the magic property) — several of these have
        // Guiding accessors (getRequirementsAttribute, getRecommendationsAttribute,
        // getOtherInformationAttribute, getPricingExtraAttribute) that return an
        // Illuminate\Support\Collection of enriched {id,name,value} rows rather
        // than the raw id-keyed array, which made every is_array() check below
        // fail silently and skip these fields from translation entirely.
        $inclusionsRaw = $guiding->getRawOriginal('inclusions');
        if ($inclusionsRaw) {
            $inclusions = is_string($inclusionsRaw) ? json_decode($inclusionsRaw, true) : $inclusionsRaw;
            if (is_array($inclusions)) {
                foreach ($inclusions as $key => $value) {
                    if (is_string($value) && !is_numeric($value)) {
                        $fields["inclusions_{$key}"] = $value;
                    }
                }
            }
        }

        $requirementsRaw = $guiding->getRawOriginal('requirements');
        if ($requirementsRaw) {
            $requirements = is_string($requirementsRaw) ? json_decode($requirementsRaw, true) : $requirementsRaw;
            if (is_array($requirements)) {
                foreach ($requirements as $key => $value) {
                    if (is_array($value) && isset($value['value']) && is_string($value['value'])) {
                        $fields["requirements_{$key}"] = $value['value'];
                    } elseif (is_string($value) && !is_numeric($value)) {
                        $fields["requirements_{$key}"] = $value;
                    }
                }
            }
        }

        $recommendationsRaw = $guiding->getRawOriginal('recommendations');
        if ($recommendationsRaw) {
            $recommendations = is_string($recommendationsRaw) ? json_decode($recommendationsRaw, true) : $recommendationsRaw;
            if (is_array($recommendations)) {
                foreach ($recommendations as $key => $value) {
                    if (is_array($value) && isset($value['value']) && is_string($value['value'])) {
                        $fields["recommendations_{$key}"] = $value['value'];
                    } elseif (is_string($value) && !is_numeric($value)) {
                        $fields["recommendations_{$key}"] = $value;
                    }
                }
            }
        }

        $otherInfoRaw = $guiding->getRawOriginal('other_information');
        if ($otherInfoRaw) {
            $otherInfo = is_string($otherInfoRaw) ? json_decode($otherInfoRaw, true) : $otherInfoRaw;
            if (is_array($otherInfo)) {
                foreach ($otherInfo as $key => $value) {
                    if (is_array($value) && isset($value['value']) && is_string($value['value'])) {
                        $fields["other_information_{$key}"] = $value['value'];
                    } elseif (is_string($value) && !is_numeric($value)) {
                        $fields["other_information_{$key}"] = $value;
                    }
                }
            }
        }

        $pricingExtraRaw = $guiding->getRawOriginal('pricing_extra');
        if ($pricingExtraRaw) {
            $pricingExtra = is_string($pricingExtraRaw) ? json_decode($pricingExtraRaw, true) : $pricingExtraRaw;
            if (is_array($pricingExtra)) {
                foreach ($pricingExtra as $key => $value) {
                    if (is_array($value) && isset($value['name']) && is_string($value['name']) && !is_numeric($value['name'])) {
                        $fields["pricing_extra_{$key}_name"] = $value['name'];
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * Store translation in database
     */
    private function storeTranslation(Guiding $guiding, string $targetLanguage, array $translatedFields): void
    {
        // Reconstruct JSON fields from individual translated fields
        $reconstructedFields = $this->reconstructJsonFields($guiding, $translatedFields);
        
        $key = [
            'source_id' => $guiding->id,
            'type' => 'guidings',
            'language' => $targetLanguage,
        ];

        $translation = Language::updateOrCreate($key, [
            'title' => $reconstructedFields['title'] ?? null,
            'json_data' => json_encode($reconstructedFields),
            'content' => md5(serialize($this->getTranslatableFields($guiding))),
            'updated_at' => now()
        ]);

        // This row used to be matched on the title too, so renaming a tour added a second
        // row while the page kept reading the first one.
        Language::where($key)->whereKeyNot($translation->getKey())->delete();

        // Clear cache for this translation
        $cacheKey = 'guiding_translation_' . $guiding->id . '_' . $targetLanguage;
        Cache::forget($cacheKey);
    }

    /**
     * Reconstruct JSON fields from individual translated fields
     */
    private function reconstructJsonFields(Guiding $guiding, array $translatedFields): array
    {
        $reconstructed = [];
        
        // Process JSON fields that were broken down into individual translations
        $jsonFields = ['inclusions', 'requirements', 'recommendations', 'other_information', 'pricing_extra'];
        
        foreach ($jsonFields as $jsonField) {
            // Raw column value, not the magic property — see getTranslatableFields()
            // for why several of these fields have accessors that return a
            // Collection rather than the raw id-keyed array.
            $rawValue = $guiding->getRawOriginal($jsonField);
            if ($rawValue) {
                $original = is_string($rawValue) ? json_decode($rawValue, true) : $rawValue;
                if (is_array($original)) {
                    $reconstructedJson = $original;
                    
                    foreach ($original as $key => $value) {
                        $translatedKey = "{$jsonField}_{$key}";
                        
                        if (isset($translatedFields[$translatedKey])) {
                            if (is_array($value) && isset($value['value'])) {
                                $reconstructedJson[$key]['value'] = $translatedFields[$translatedKey];
                            } else {
                                $reconstructedJson[$key] = $translatedFields[$translatedKey];
                            }
                            // Remove from main array to avoid duplication
                            unset($translatedFields[$translatedKey]);
                        }
                        
                        // Handle pricing_extra name specifically
                        if ($jsonField === 'pricing_extra') {
                            $nameKey = "{$jsonField}_{$key}_name";
                            if (isset($translatedFields[$nameKey])) {
                                $reconstructedJson[$key]['name'] = $translatedFields[$nameKey];
                                unset($translatedFields[$nameKey]);
                            }
                        }
                    }
                    
                    $reconstructed[$jsonField] = $reconstructedJson;
                }
            }
        }
        
        // Add remaining non-JSON fields
        $reconstructed = array_merge($reconstructed, $translatedFields);
        
        return $reconstructed;
    }

    /**
     * Free-text rows of requirements/recommendations/other_information that the existing
     * $targetLanguage translation lacks, keyed like getTranslatableFields() ("requirements_3").
     * Translations made before getTranslatableFields() read the raw columns stored these
     * fields as [], so the tour page showed the main-language text.
     *
     * @return array<string, string>
     */
    public function missingListRows(Guiding $guiding, string $targetLanguage): array
    {
        $translation = $this->findTranslation($guiding, $targetLanguage);
        if ($translation === null) {
            return [];
        }

        $data = is_array($translation->json_data) ? $translation->json_data : [];
        $sourceFields = $this->getTranslatableFields($guiding);
        $missing = [];

        foreach (self::LIST_TEXT_FIELDS as $field) {
            $translatedIds = collect(Guiding::translatedListRows($data[$field] ?? []))
                ->filter(fn (array $row) => is_string($row['value'] ?? null) && trim($row['value']) !== '')
                ->map(fn (array $row) => (string) $row['id'])
                ->all();

            foreach (decode_if_json($guiding->getRawOriginal($field), true) ?: [] as $key => $value) {
                $id = (string) (is_array($value) && isset($value['id']) ? $value['id'] : $key);
                $fieldKey = "{$field}_{$key}";
                if (isset($sourceFields[$fieldKey]) && ! in_array($id, $translatedIds, true)) {
                    $missing[$fieldKey] = $sourceFields[$fieldKey];
                }
            }
        }

        return $missing;
    }

    /**
     * Translate only the rows missingListRows() reports and merge them into the existing
     * translation, leaving every other translated field (and admin edits) untouched.
     *
     * @return int Number of rows translated
     */
    public function translateMissingListRows(Guiding $guiding, string $targetLanguage, ?string $engine = null): int
    {
        $missing = $this->missingListRows($guiding, $targetLanguage);
        if ($missing === []) {
            return 0;
        }

        $translated = $this->batchTranslateWithGoogle($missing, $targetLanguage, $guiding->language ?? 'de', $engine);
        $translation = $this->findTranslation($guiding, $targetLanguage);
        $data = is_array($translation->json_data) ? $translation->json_data : [];
        $count = 0;

        foreach (self::LIST_TEXT_FIELDS as $field) {
            $rows = Guiding::translatedListRows($data[$field] ?? []);
            $changed = false;

            foreach (decode_if_json($guiding->getRawOriginal($field), true) ?: [] as $key => $value) {
                $text = $translated["{$field}_{$key}"] ?? null;
                if (! isset($missing["{$field}_{$key}"]) || ! is_string($text) || trim($text) === '') {
                    continue;
                }

                $id = is_array($value) && isset($value['id']) ? $value['id'] : $key;
                $rows = array_values(array_filter($rows, fn (array $row) => (string) $row['id'] !== (string) $id));
                $rows[] = ['id' => $id, 'value' => $text];
                $changed = true;
                $count++;
            }

            if ($changed) {
                $data[$field] = $rows;
            }
        }

        if ($count > 0) {
            $translation->json_data = $data;
            $translation->save();
            Cache::forget('guiding_translation_'.$guiding->id.'_'.$targetLanguage);
        }

        return $count;
    }

    private function findTranslation(Guiding $guiding, string $targetLanguage): ?Language
    {
        return Language::where([
            'source_id' => $guiding->id,
            'type' => 'guidings',
            'language' => $targetLanguage,
        ])->first();
    }

    /**
     * Check if guiding has significant changes requiring retranslation
     */
    public function hasSignificantChanges(Guiding $guiding, string $targetLanguage): bool
    {
        $translation = Language::where([
            'source_id' => $guiding->id,
            'type' => 'guidings',
            'language' => $targetLanguage
        ])->first();

        if (!$translation) {
            return true; // No translation exists
        }

        // Compare content hash
        $currentHash = md5(serialize($this->getTranslatableFields($guiding)));
        return $translation->content !== $currentHash;
    }

    /**
     * Get translated guiding data
     */
    public function getTranslatedGuiding(Guiding $guiding, string $targetLanguage): ?array
    {
        if ($guiding->language === $targetLanguage) {
            return null; // Return null for same language, use original
        }

        $cacheKey = 'guiding_translation_' . $guiding->id . '_' . $targetLanguage;
        
        return Cache::remember($cacheKey, 3600, function() use ($guiding, $targetLanguage) {
            $translation = Language::where([
                'source_id' => $guiding->id,
                'type' => 'guidings',
                'language' => $targetLanguage
            ])->first();

            if ($translation && $translation->json_data) {
                if (is_array($translation->json_data)) {
                    return $translation->json_data;
                }
                return json_decode($translation->json_data, true);
            }

            return null;
        });
    }

    /**
     * Load translations for multiple guidings in one query (from Language table only).
     * Use this for lists to avoid N+1. Returns map: guiding_id => json_data array.
     *
     * @param array $guidingIds
     * @param string $targetLanguage
     * @return array<int, array>
     */
    public function getTranslatedGuidingsBatch(array $guidingIds, string $targetLanguage): array
    {
        if (empty($guidingIds)) {
            return [];
        }

        $translations = Language::where('type', 'guidings')
            ->whereIn('source_id', $guidingIds)
            ->where('language', $targetLanguage)
            ->get();

        $map = [];
        foreach ($translations as $row) {
            $id = (int) $row->source_id;
            $data = $row->json_data;
            if ($data !== null) {
                $map[$id] = is_array($data) ? $data : (array) json_decode($data, true);
            }
        }

        return $map;
    }

    /**
     * Store relation translations
     */
    private function storeRelationTranslations(Guiding $guiding, string $targetLanguage, array $translatedRelations): void
    {
        Language::updateOrCreate(
            [
                'source_id' => $guiding->id,
                'type' => 'guidings_relations',
                'language' => $targetLanguage
            ],
            [
                'json_data' => json_encode($translatedRelations),
                'updated_at' => now()
            ]
        );
    }

    /**
     * Mark content as updated (for tracking purposes)
     */
    public function markContentUpdated(Guiding $guiding): void
    {
        $guiding->touch();
        
        // Clear all translation caches for this guiding
        $languages = ['en', 'de', 'es', 'fr', 'it'];
        foreach ($languages as $language) {
            $cacheKey = 'guiding_translation_' . $guiding->id . '_' . $language;
            Cache::forget($cacheKey);
        }
    }

    /**
     * Get guidings that need translation based on admin changes
     */
    public function getGuidingsNeedingTranslation(): array
    {
        // Return guidings that have been updated recently
        return Guiding::where('updated_at', '>', Carbon::now()->subDays(7))
            ->where('status', 1)
            ->pluck('id')
            ->toArray();
    }

    /**
     * Check if a guiding has an existing translation in the Language table for a given language.
     */
    public function hasTranslation(Guiding $guiding, string $targetLanguage): bool
    {
        if ($guiding->language === $targetLanguage) {
            return true; // Same as source, no translation row needed
        }

        return Language::where([
            'source_id' => $guiding->id,
            'type' => 'guidings',
            'language' => $targetLanguage
        ])->exists();
    }

    /**
     * Get guidings that are missing at least one translation for the given target languages.
     *
     * @param  array  $targetLanguages  e.g. ['en', 'de']
     * @param  int|null  $status  Filter by status (1 = active). Null = all statuses.
     * @return \Illuminate\Support\Collection Guiding models
     */
    public function getGuidingsMissingTranslations(array $targetLanguages, ?int $status = 1): Collection
    {
        $query = Guiding::query()->with(['user', 'guidingTargets', 'guidingMethods', 'guidingWaters']);

        if ($status !== null) {
            $query->where('status', $status);
        }

        $guidings = $query->orderBy('id')->get();

        return $guidings->filter(function (Guiding $guiding) use ($targetLanguages) {
            foreach ($targetLanguages as $lang) {
                if (!$this->hasTranslation($guiding, $lang)) {
                    return true; // Missing at least one language
                }
            }
            return false;
        })->values();
    }

    /**
     * Get target languages for which this guiding has no translation (same defaults as GuidingTranslationCommand).
     *
     * @param array $targetLanguages e.g. ['en', 'de']
     * @return array Language codes that are missing for this guiding
     */
    public function getMissingLanguages(Guiding $guiding, array $targetLanguages = ['en', 'de']): array
    {
        $missing = [];
        foreach ($targetLanguages as $lang) {
            if (!$this->hasTranslation($guiding, $lang)) {
                $missing[] = $lang;
            }
        }
        return $missing;
    }

    /**
     * Default target languages used by the translation command and UI (EN, DE).
     */
    public static function defaultTargetLanguages(): array
    {
        return ['en', 'de'];
    }

    /**
     * Batch translate fields, defaulting to the free Google engine. Pass $engine = 'gemini'
     * to force the paid engine for a one-off high-quality re-translation.
     */
    private function batchTranslateWithGoogle(array $fields, string $toLanguage, string $fromLanguage = 'de', ?string $engine = null): array
    {
        if ($engine === 'gemini') {
            try {
                return TranslationEngineFactory::make('gemini')->batchTranslate($fields, $toLanguage, $fromLanguage);
            } catch (Throwable $e) {
                Log::error('Gemini guiding translation failed, falling back to Google Translate', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->translator->batchTranslate($fields, $toLanguage, $fromLanguage);
    }
}