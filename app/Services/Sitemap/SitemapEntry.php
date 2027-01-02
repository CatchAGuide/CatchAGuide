<?php

namespace App\Services\Sitemap;

/**
 * One <url> in a sitemap. No changefreq/priority: Google ignores both.
 */
final class SitemapEntry
{
    /**
     * @param  ?string  $lastmod  When the page's own content or listing set last changed — never
     *                            the generation time. Null omits the tag rather than inventing one.
     * @param  array<string, string>  $alternates  hreflang code => absolute URL. Left empty, the
     *                                              generator derives en/de/x-default from the
     *                                              path (see SitemapGenerator).
     * @param  bool  $localized  False for pages with no counterpart on the other locale's domain
     *                           (e.g. magazine articles, which are written per language).
     */
    public function __construct(
        public readonly string $loc,
        public readonly ?string $lastmod = null,
        public readonly array $alternates = [],
        public readonly bool $localized = true,
        // Human name of the page (listing title, place, species). Not written to the XML; the
        // admin editor's internal link picker (EditorLinkIndex) searches it.
        public readonly ?string $label = null,
    ) {}

    public static function make(
        string $loc,
        ?string $lastmod = null,
        array $alternates = [],
        bool $localized = true,
        ?string $label = null,
    ): self {
        return new self($loc, $lastmod, $alternates, $localized, $label);
    }

    public function withLabel(?string $label): self
    {
        return new self($this->loc, $this->lastmod, $this->alternates, $this->localized, $label);
    }

    public function withAlternates(array $alternates): self
    {
        return new self($this->loc, $this->lastmod, $alternates, $this->localized, $this->label);
    }
}
