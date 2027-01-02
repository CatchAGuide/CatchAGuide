<?php

namespace App\Services\Legal;

use App\Enums\LegalPage;
use App\Models\TermsConsent;
use App\Models\TermsSection;
use App\Models\TermsSectionTranslation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Stores the terms consent of a checkout (CRM D41): every checkout shows the AGB link above its
 * submit button, so submitting is the consent (method submit_notice). The version is the time the
 * AGB text last changed. Recording never stops a checkout: an error is only reported.
 */
class TermsConsentRecorder
{
    public function record(Model $consentable, ?string $language = null, string $method = TermsConsent::METHOD_SUBMIT_NOTICE): ?TermsConsent
    {
        try {
            return TermsConsent::query()->firstOrCreate(
                ['consentable_type' => $consentable->getMorphClass(), 'consentable_id' => $consentable->getKey()],
                [
                    'method' => $method,
                    'terms_version' => $this->version(),
                    'language' => in_array($language, ['de', 'en'], true) ? $language : app()->getLocale(),
                    'accepted_at' => Carbon::now(),
                ],
            );
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function for(Model $consentable): ?TermsConsent
    {
        return TermsConsent::query()
            ->where('consentable_type', $consentable->getMorphClass())
            ->where('consentable_id', $consentable->getKey())
            ->first();
    }

    /**
     * When the AGB sections or their translations last changed, e.g. "2026-12-15 10:04".
     */
    public function version(): ?string
    {
        return Cache::remember('terms-consent-version', 600, function () {
            $sectionIds = TermsSection::forPage(LegalPage::Terms)->active()->pluck('id');
            $latest = collect([
                TermsSection::query()->whereKey($sectionIds)->max('updated_at'),
                TermsSectionTranslation::query()->whereIn('terms_section_id', $sectionIds)->max('updated_at'),
            ])->filter()->max();

            return $latest !== null ? Carbon::parse($latest)->format('Y-m-d H:i') : null;
        });
    }
}
