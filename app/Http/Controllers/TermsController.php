<?php

namespace App\Http\Controllers;

use App\Enums\LegalPage;
use App\Models\TermsSection;
use App\Services\Legal\LegalPageContentService;
use Illuminate\Support\Collection;

class TermsController extends Controller
{
    public function __construct(private readonly LegalPageContentService $content)
    {
    }

    public function show($sectionId = null)
    {
        if (!$this->shouldUseDynamicTerms()) {
            return view('pages.law.agb-static');
        }

        $locale = $this->locale();
        $sections = $this->content->sections(LegalPage::Terms);

        if ($sections->isEmpty()) {
            return view('pages.law.agb-static');
        }

        $current = $sectionId !== null
            ? $sections->firstWhere('id', (int) $sectionId)
            : $sections->first();
        abort_unless($current, 404);

        $navItems = $this->buildNav($sections, $locale, $current->id);
        $activeIndex = collect($navItems)->search(fn ($item) => $item['active']);

        return view('pages.law.agb-dynamic', [
            'locale' => $locale,
            'navItems' => $navItems,
            'translation' => $this->content->translationFor($current, $locale),
            'sectionNumber' => $activeIndex + 1,
            'prevItem' => $navItems[$activeIndex - 1] ?? null,
            'nextItem' => $navItems[$activeIndex + 1] ?? null,
        ]);
    }

    public function dataProtection()
    {
        $sections = $this->content->renderable(LegalPage::Privacy, $this->locale());

        if ($sections === []) {
            return view('pages.law.data-protection', ['navItems' => null]);
        }

        return view('pages.law.legal-dynamic', [
            'sections' => $sections,
            'pageTitle' => __('data-protection.dataProt'),
            'breadcrumb' => __('message.data-protection'),
            'subtitle' => __('data-protection.generalInformationMsg'),
            'icon' => 'fa-lock',
        ]);
    }

    public function imprint()
    {
        $sections = $this->content->renderable(LegalPage::Imprint, $this->locale());

        if ($sections === []) {
            return view('pages.law.imprint');
        }

        return view('pages.law.legal-dynamic', [
            'sections' => $sections,
            'pageTitle' => ucwords(__('message.imprint')),
            'breadcrumb' => __('message.imprint'),
            'subtitle' => null,
            'icon' => 'fa-building',
        ]);
    }

    private function shouldUseDynamicTerms(): bool
    {
        return (bool) config('terms.dynamic_enabled', false);
    }

    private function locale(): string
    {
        return app()->getLocale() === 'en' ? 'en' : 'de';
    }

    private function buildNav(Collection $sections, string $locale, int $activeId): array
    {
        return $sections->map(fn (TermsSection $section) => [
            'key' => 'section-' . $section->id,
            'title' => $this->content->translationFor($section, $locale)->title,
            'url' => route('law.agb', ['section' => $section->id]),
            'active' => $section->id === $activeId,
        ])->values()->all();
    }
}
