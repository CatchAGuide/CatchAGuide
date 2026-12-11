<?php

namespace App\Services\Legal;

use App\Enums\LegalPage;
use App\Models\TermsSection;
use App\Models\TermsSectionTranslation;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

/**
 * Copies the static (Blade) Imprint and Privacy Policy text into `terms_sections`,
 * so the admin can edit it. Runs once per page: it does nothing when the page
 * already has sections.
 */
class LegalPageStaticImporter
{
    private const LANGUAGES = ['de', 'en'];

    private const STATIC_BODIES = [
        'imprint' => 'pages.law.partials.imprint-static-body',
        'privacy' => 'pages.law.partials.data-protection-static-body',
    ];

    /**
     * @return int number of sections created
     */
    public function importIfEmpty(LegalPage $page): int
    {
        $view = self::STATIC_BODIES[$page->value] ?? null;

        if ($view === null || TermsSection::forPage($page)->exists()) {
            return 0;
        }

        $byLanguage = [];
        foreach (self::LANGUAGES as $language) {
            $html = $this->render($view, $language);
            $byLanguage[$language] = $page === LegalPage::Privacy
                ? $this->splitByH2($html)
                : [['title' => $this->imprintTitle($language), 'content' => $this->imprintHeadings($html)]];
        }

        // Both languages must line up section by section; otherwise keep each as one block.
        $counts = array_map('count', $byLanguage);
        if (count(array_unique($counts)) !== 1) {
            foreach (self::LANGUAGES as $language) {
                $byLanguage[$language] = [[
                    'title' => $this->pageTitle($page, $language),
                    'content' => $this->render($view, $language),
                ]];
            }
        }

        $total = count($byLanguage[self::LANGUAGES[0]]);

        DB::transaction(function () use ($page, $byLanguage, $total) {
            for ($i = 0; $i < $total; $i++) {
                $section = TermsSection::create([
                    'page' => $page->value,
                    'sort_order' => $i + 1,
                    'is_active' => true,
                ]);

                foreach ($byLanguage as $language => $sections) {
                    TermsSectionTranslation::create([
                        'terms_section_id' => $section->id,
                        'language' => $language,
                        'title' => mb_substr($sections[$i]['title'], 0, 255),
                        'content' => $sections[$i]['content'],
                    ]);
                }
            }
        });

        return $total;
    }

    private function render(string $view, string $language): string
    {
        $previous = App::getLocale();
        App::setLocale($language);

        try {
            $html = view($view)->render();
        } finally {
            App::setLocale($previous);
        }

        // Internal links must work on both domains: make them root-relative.
        $html = str_replace(rtrim(url('/'), '/') . '/', '/', $html);

        return $this->tidy($html);
    }

    /**
     * Splits the privacy body into one section per <h2>. The heading's leading
     * number ("3." / "3. ") is dropped because the page numbers sections itself.
     *
     * @return array<int, array{title: string, content: string}>
     */
    private function splitByH2(string $html): array
    {
        $parts = preg_split('/<h2[^>]*>(.*?)<\/h2>/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $sections = [];

        // $parts = [before, title1, body1, title2, body2, ...]
        for ($i = 1; $i < count($parts); $i += 2) {
            $title = trim(html_entity_decode(strip_tags($parts[$i]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $title = preg_replace('/^\d+\.\s*/u', '', $title);

            $sections[] = [
                'title' => $title,
                'content' => $this->tidy($parts[$i + 1] ?? ''),
            ];
        }

        return $sections;
    }

    /** The imprint's sub-headings sit under the section's h2 on the page, so they become h3. */
    private function imprintHeadings(string $html): string
    {
        return preg_replace('/<(\/?)h5>/i', '<$1h3>', $html);
    }

    private function tidy(string $html): string
    {
        $html = preg_replace('/^[ \t]+/m', '', $html);
        // Drop the spacer lines (<br><br><br><br>) the static pages used between blocks.
        $html = preg_replace('/^(?:<br>\s*){2,}$/m', '', $html);
        $html = preg_replace('/<\/p>\s*<br>\s*$/m', '</p>', $html);
        $html = preg_replace('/\n{2,}/', "\n", $html);

        return trim($html);
    }

    private function imprintTitle(string $language): string
    {
        return __('message.imprint', [], $language);
    }

    private function pageTitle(LegalPage $page, string $language): string
    {
        return match ($page) {
            LegalPage::Imprint => $this->imprintTitle($language),
            LegalPage::Privacy => __('message.data-protection', [], $language),
            LegalPage::Terms => __('message.term-conditions', [], $language),
        };
    }
}
