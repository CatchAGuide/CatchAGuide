<?php

namespace App\Services\Legal;

use App\Enums\LegalPage;
use App\Models\TermsSection;
use App\Models\TermsSectionTranslation;
use Illuminate\Support\Collection;

/**
 * Reads the admin-managed sections of a legal page (T&C, privacy policy, imprint).
 */
class LegalPageContentService
{
    /**
     * Active sections of the page that have at least one translation, in admin order.
     *
     * @return Collection<int, TermsSection>
     */
    public function sections(LegalPage $page): Collection
    {
        return TermsSection::forPage($page)
            ->active()
            ->ordered()
            ->with('translations')
            ->get()
            ->filter(fn (TermsSection $section) => $section->translations->isNotEmpty())
            ->values();
    }

    /**
     * The locale's translation, falling back to whichever exists, so a missing
     * translation never produces an empty section.
     */
    public function translationFor(TermsSection $section, string $locale): TermsSectionTranslation
    {
        return $section->translations->firstWhere('language', $locale)
            ?? $section->translations->first();
    }

    /**
     * Sections as [id, title, content] in the given locale, ready for the view.
     *
     * @return array<int, array{id: int, title: string, content: string}>
     */
    public function renderable(LegalPage $page, string $locale): array
    {
        return $this->sections($page)->map(function (TermsSection $section) use ($locale) {
            $translation = $this->translationFor($section, $locale);

            return [
                'id' => $section->id,
                'title' => $translation->title,
                'content' => $translation->content,
            ];
        })->all();
    }
}
