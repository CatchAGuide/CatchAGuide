<?php

namespace App\Console\Commands;

use App\Contracts\Sitemap\SitemapContributorInterface;
use App\Services\Seo\IndexNow\IndexNowSubmitter;
use App\Services\Sitemap\SitemapContext;
use Illuminate\Console\Command;

/**
 * Hourly IndexNow ping for product and article pages, so a listing published or edited today
 * reaches Bing within the hour instead of waiting for the daily sitemap run (which pings every
 * section, facets included, through SitemapGenerator).
 *
 * Both paths share IndexNowSubmitter's state, so a URL is only sent again when its lastmod moves.
 */
class SubmitIndexNow extends Command
{
    /** Sitemap sections cheap enough to rebuild every hour. */
    private const HOURLY_SECTIONS = ['tours', 'holidays', 'magazine'];

    protected $signature = 'indexnow:submit
        {--all : Every sitemap section, not only tours, holidays and magazine}
        {--lang=all : en, de or all}
        {--dry-run : Count what would be sent without sending or saving state (works while disabled)}';

    protected $description = 'Send new, changed and removed sitemap URLs to IndexNow (Bing)';

    public function handle(IndexNowSubmitter $submitter): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if (! $submitter->enabled() && ! $dryRun) {
            $this->warn('IndexNow is disabled (set INDEXNOW_ENABLED=true and INDEXNOW_KEY). Use --dry-run to preview.');

            return self::SUCCESS;
        }

        $baseUrls = array_filter([
            'en' => rtrim((string) config('cag.en_app_url'), '/'),
            'de' => rtrim((string) config('cag.de_app_url'), '/'),
        ]);
        $lang = (string) $this->option('lang');
        if ($lang !== 'all') {
            $baseUrls = array_intersect_key($baseUrls, [$lang => true]);
        }

        /** @var iterable<SitemapContributorInterface> $contributors */
        $contributors = app()->tagged('sitemap.contributors');
        $previousLocale = app()->getLocale();
        $failed = false;

        try {
            foreach ($baseUrls as $code => $baseUrl) {
                // Content lookups resolve against the app locale, as in SitemapGenerator.
                app()->setLocale($code);
                $context = new SitemapContext($baseUrl, $code);

                foreach ($contributors as $contributor) {
                    if (! $this->option('all') && ! in_array($contributor->key(), self::HOURLY_SECTIONS, true)) {
                        continue;
                    }

                    $result = $submitter->submitChanges($code, $contributor->key(), $contributor->entries($context), $dryRun);
                    $failed = $failed || $result['status'] === 'failed';
                    $this->line(sprintf(
                        '%s %-16s %-14s changed %d, removed %d, sent %d',
                        $code,
                        $contributor->key(),
                        $result['status'],
                        $result['changed'],
                        $result['removed'],
                        $result['submitted'],
                    ));
                }
            }
        } finally {
            app()->setLocale($previousLocale);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
