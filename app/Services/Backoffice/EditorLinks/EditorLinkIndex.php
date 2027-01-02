<?php

namespace App\Services\Backoffice\EditorLinks;

use App\Contracts\Sitemap\SitemapContributorInterface;
use App\Services\Sitemap\SitemapContext;
use App\Services\Sitemap\SitemapEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Our own pages for the admin editor's link dialog (Jodit's `link.list`, filtered as you type and
 * suggested from the selected text). The pages are exactly the sitemap's (the same contributors):
 * indexable, self-canonical, inventory-gated, no query parameters, so a picked link never points at
 * a thin, noindexed or redirecting URL. Plus a few noindex pages that texts still link to (contact,
 * legal).
 *
 * A page that exists on both domains is linked by path ("/guidings/offer/…"), so the link works in
 * German and English text alike; a page of one domain only (magazine and guide articles) is linked
 * with its full address. Labels and types follow the admin's language. Built for both sites and
 * cached (about 3 s cold locally for ~1,150 pages).
 */
class EditorLinkIndex
{
    private const CACHE_VERSION = 1;

    /** Linkable pages that are not in the sitemap because they render noindex. */
    private const EXTRA_PATHS = ['/contact', '/agb', '/data-protection', '/imprint'];

    /** Order of the list: hubs and places first, then products, then articles. */
    private const KIND_ORDER = [
        'page', 'destination', 'target', 'tours_country', 'tours_region', 'tours_target', 'tours_method',
        'holidays_country', 'holidays_target', 'tour', 'camp', 'trip', 'magazine', 'magazine_category', 'guide_article',
    ];

    /**
     * @param  iterable<SitemapContributorInterface>  $contributors
     * @param  array<string, string>  $baseUrls  language => site root, e.g. ['de' => 'https://catchaguide.de']
     */
    public function __construct(
        private readonly iterable $contributors,
        private readonly array $baseUrls,
    ) {}

    /**
     * @return list<array{text: string, url: string, description: string}>
     */
    public function links(string $uiLang): array
    {
        $uiLang = array_key_exists($uiLang, $this->baseUrls) ? $uiLang : (string) array_key_first($this->baseUrls);

        // Fresh for an hour; up to a day old it is still served while it rebuilds after the response.
        return Cache::flexible($this->cacheKey($uiLang), [3600, 86400], fn () => $this->build($uiLang));
    }

    public function forget(): void
    {
        foreach (array_keys($this->baseUrls) as $lang) {
            Cache::forget($this->cacheKey($lang));
        }
    }

    private function cacheKey(string $uiLang): string
    {
        return 'editor-link-list:v'.self::CACHE_VERSION.':'.$uiLang;
    }

    /**
     * @return list<array{text: string, url: string, description: string}>
     */
    private function build(string $uiLang): array
    {
        $items = [];
        $seen = [];

        // The admin's language first: its labels win for pages both sites share.
        $languages = array_unique(array_merge([$uiLang], array_keys($this->baseUrls)));
        foreach ($languages as $lang) {
            $baseUrl = rtrim((string) $this->baseUrls[$lang], '/');
            if ($baseUrl === '') {
                continue;
            }

            foreach ($this->entries($lang, $baseUrl) as [$entry, $section]) {
                $item = $this->item($entry, $section, $baseUrl, $uiLang);
                if ($item !== null && ! isset($seen[$item['url']])) {
                    $seen[$item['url']] = true;
                    $items[] = $item;
                }
            }
        }

        $order = array_flip(self::KIND_ORDER);
        usort($items, fn (array $a, array $b) => [$order[$a['kind']] ?? 99, Str::lower($a['text'])]
            <=> [$order[$b['kind']] ?? 99, Str::lower($b['text'])]);

        return array_map(fn (array $item) => [
            'text' => $item['text'],
            'url' => $item['url'],
            'description' => $item['description'],
        ], $items);
    }

    /**
     * @return iterable<array{0: SitemapEntry, 1: string}>
     */
    private function entries(string $lang, string $baseUrl): iterable
    {
        $context = new SitemapContext($baseUrl, $lang);

        // Content lookups (CMS copy, labels) resolve against the app locale, as in SitemapGenerator.
        $previousLocale = app()->getLocale();
        app()->setLocale($lang);

        try {
            $entries = [];
            foreach ($this->contributors as $contributor) {
                foreach ($contributor->entries($context) as $entry) {
                    $entries[] = [$entry, $contributor->key()];
                }
            }
        } finally {
            app()->setLocale($previousLocale);
        }

        foreach (self::EXTRA_PATHS as $path) {
            $entries[] = [SitemapEntry::make($baseUrl.$path), 'pages'];
        }

        return $entries;
    }

    /**
     * @return array{text: string, url: string, description: string, kind: string}|null
     */
    private function item(SitemapEntry $entry, string $section, string $baseUrl, string $uiLang): ?array
    {
        if (! str_starts_with($entry->loc, $baseUrl)) {
            return null;
        }

        $path = substr($entry->loc, strlen($baseUrl)) ?: '/';
        $decoded = rawurldecode($path);
        $kind = EditorLinkKind::for($section, $decoded);
        $description = __('admin.rich_editor.link_kinds.'.$kind, [], $uiLang);
        if (! $entry->localized) {
            $description .= ' · '.parse_url($baseUrl, PHP_URL_HOST);
        }

        return [
            'text' => trim((string) $entry->label) ?: $this->hubLabel($decoded, $uiLang),
            'url' => $entry->localized ? $path : $entry->loc,
            'description' => $description,
            'kind' => $kind,
        ];
    }

    /** Hub pages have no model name: a copy key per path, else the last URL segment made readable. */
    private function hubLabel(string $path, string $uiLang): string
    {
        $key = 'admin.rich_editor.link_pages.'.(trim(str_replace('/', '_', $path), '_') ?: 'home');
        $label = __($key, [], $uiLang);

        return $label !== $key ? $label : Str::headline(basename($path));
    }
}
