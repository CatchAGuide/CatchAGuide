<?php

namespace App\Services\Seo\IndexNow;

use App\Contracts\Seo\IndexNowClientInterface;
use App\Services\Sitemap\SitemapEntry;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Tells IndexNow about sitemap URLs that are new, changed (different lastmod) or gone since the
 * last run.
 *
 * It works on sitemap entries on purpose: the sitemap contributors already decide which URLs are
 * indexable, canonical and free of query params, and what their real lastmod is. So IndexNow
 * only ever hears about URLs we also put in a sitemap, and a listing that's unpublished or
 * deleted is reported once as removed (Bing then recrawls it and drops it).
 *
 * State is one JSON file per language and sitemap section (loc => lastmod) on the local disk.
 * It's written only after every batch was accepted, so a failed run is offered again next time.
 */
final class IndexNowSubmitter
{
    /** IndexNow's per-request limit. */
    private const BATCH_SIZE = 10000;

    public function __construct(
        private readonly IndexNowClientInterface $client,
        private readonly bool $enabled,
        private readonly string $disk = 'local',
        private readonly string $stateDirectory = 'indexnow',
    ) {}

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @param  iterable<SitemapEntry>  $entries  One sitemap section's entries for one language.
     * @return array{status: string, changed: int, removed: int, submitted: int}
     */
    public function submitChanges(string $lang, string $section, iterable $entries, bool $dryRun = false): array
    {
        $result = ['status' => 'disabled', 'changed' => 0, 'removed' => 0, 'submitted' => 0];
        if (! $this->enabled && ! $dryRun) {
            return $result;
        }

        $current = [];
        foreach ($entries as $entry) {
            if ($entry instanceof SitemapEntry && str_starts_with($entry->loc, 'https://')) {
                $current[$entry->loc] = (string) $entry->lastmod;
            }
        }

        $previous = $this->readState($lang, $section);

        // A section that suddenly lists nothing is far more likely a broken query than a site
        // with no pages left. Reporting every URL as removed would only waste crawl budget.
        if ($current === [] && ! empty($previous)) {
            Log::warning('indexnow.empty_section_skipped', ['lang' => $lang, 'section' => $section, 'previous' => count($previous)]);

            return ['status' => 'skipped_empty'] + $result;
        }

        $previous ??= [];
        $changed = array_keys(array_filter(
            $current,
            fn (string $lastmod, string $loc) => ! array_key_exists($loc, $previous) || $previous[$loc] !== $lastmod,
            ARRAY_FILTER_USE_BOTH,
        ));
        $removed = array_keys(array_diff_key($previous, $current));
        $urls = array_values(array_unique(array_merge($changed, $removed)));

        $result['changed'] = count($changed);
        $result['removed'] = count($removed);

        if ($dryRun) {
            return ['status' => 'dry_run'] + $result;
        }

        if ($urls === []) {
            $this->writeState($lang, $section, $current);

            return ['status' => 'unchanged'] + $result;
        }

        $allAccepted = true;
        foreach ($this->byHost($urls) as $host => $hostUrls) {
            foreach (array_chunk($hostUrls, self::BATCH_SIZE) as $batch) {
                if ($this->client->submit($host, $batch)) {
                    $result['submitted'] += count($batch);
                } else {
                    $allAccepted = false;
                }
            }
        }

        if ($allAccepted) {
            $this->writeState($lang, $section, $current);
        }

        return ['status' => $allAccepted ? 'submitted' : 'failed'] + $result;
    }

    /**
     * @param  list<string>  $urls
     * @return array<string, list<string>>
     */
    private function byHost(array $urls): array
    {
        $groups = [];
        foreach ($urls as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $groups[$host][] = $url;
            }
        }

        return $groups;
    }

    /**
     * @return array<string, string>|null  Null when this section was never submitted.
     */
    private function readState(string $lang, string $section): ?array
    {
        $path = $this->statePath($lang, $section);
        $disk = Storage::disk($this->disk);
        if (! $disk->exists($path)) {
            return null;
        }

        $data = json_decode((string) $disk->get($path), true);

        return is_array($data) ? array_map('strval', $data) : null;
    }

    /**
     * @param  array<string, string>  $state
     */
    private function writeState(string $lang, string $section, array $state): void
    {
        Storage::disk($this->disk)->put(
            $this->statePath($lang, $section),
            json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    private function statePath(string $lang, string $section): string
    {
        $safe = fn (string $value) => preg_replace('/[^a-z0-9_-]/i', '', $value);

        return $this->stateDirectory . '/' . $safe($lang) . '-' . $safe($section) . '.json';
    }
}
