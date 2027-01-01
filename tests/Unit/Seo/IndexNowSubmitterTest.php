<?php

namespace Tests\Unit\Seo;

use App\Contracts\Seo\IndexNowClientInterface;
use App\Services\Seo\IndexNow\IndexNowSubmitter;
use App\Services\Sitemap\SitemapEntry;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IndexNowSubmitterTest extends TestCase
{
    private RecordingIndexNowClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->client = new RecordingIndexNowClient();
    }

    public function test_first_run_sends_every_url_grouped_by_host(): void
    {
        $result = $this->submitter()->submitChanges('de', 'tours', [
            SitemapEntry::make('https://catchaguide.de/guidings/offer/a', '2026-12-01T10:00:00+01:00'),
            SitemapEntry::make('https://catchaguide.de/guidings/offer/b'),
        ]);

        $this->assertSame('submitted', $result['status']);
        $this->assertSame(2, $result['submitted']);
        $this->assertSame([
            ['catchaguide.de', ['https://catchaguide.de/guidings/offer/a', 'https://catchaguide.de/guidings/offer/b']],
        ], $this->client->calls);
    }

    public function test_only_new_changed_and_removed_urls_are_sent_afterwards(): void
    {
        $submitter = $this->submitter();
        $submitter->submitChanges('de', 'tours', [
            SitemapEntry::make('https://catchaguide.de/guidings/offer/a', '2026-12-01'),
            SitemapEntry::make('https://catchaguide.de/guidings/offer/b', '2026-12-01'),
            SitemapEntry::make('https://catchaguide.de/guidings/offer/c', '2026-12-01'),
        ]);
        $this->client->calls = [];

        $unchanged = $submitter->submitChanges('de', 'tours', [
            SitemapEntry::make('https://catchaguide.de/guidings/offer/a', '2026-12-01'),
            SitemapEntry::make('https://catchaguide.de/guidings/offer/b', '2026-12-01'),
            SitemapEntry::make('https://catchaguide.de/guidings/offer/c', '2026-12-01'),
        ]);
        $this->assertSame('unchanged', $unchanged['status']);
        $this->assertSame([], $this->client->calls);

        $result = $submitter->submitChanges('de', 'tours', [
            SitemapEntry::make('https://catchaguide.de/guidings/offer/a', '2026-12-01'),
            SitemapEntry::make('https://catchaguide.de/guidings/offer/b', '2026-12-07'),
            SitemapEntry::make('https://catchaguide.de/guidings/offer/d', '2026-12-07'),
        ]);

        $this->assertSame(['status' => 'submitted', 'changed' => 2, 'removed' => 1, 'submitted' => 3], $result);
        $this->assertSame([[
            'catchaguide.de',
            ['https://catchaguide.de/guidings/offer/b', 'https://catchaguide.de/guidings/offer/d', 'https://catchaguide.de/guidings/offer/c'],
        ]], $this->client->calls);
    }

    public function test_a_rejected_batch_is_offered_again_next_run(): void
    {
        $entries = [SitemapEntry::make('https://catchaguide.com/vacations/camps/x', '2026-12-01')];

        $this->client->accept = false;
        $this->assertSame('failed', $this->submitter()->submitChanges('en', 'holidays', $entries)['status']);

        $this->client->accept = true;
        $this->client->calls = [];
        $this->assertSame('submitted', $this->submitter()->submitChanges('en', 'holidays', $entries)['status']);
        $this->assertCount(1, $this->client->calls);
    }

    public function test_a_section_that_suddenly_lists_nothing_is_not_reported_as_removed(): void
    {
        $submitter = $this->submitter();
        $submitter->submitChanges('de', 'magazine', [SitemapEntry::make('https://catchaguide.de/angelmagazin/a', '2026-12-01')]);
        $this->client->calls = [];

        $this->assertSame('skipped_empty', $submitter->submitChanges('de', 'magazine', [])['status']);
        $this->assertSame([], $this->client->calls);

        // The earlier state is kept, so the article isn't resent once the section is back.
        $submitter->submitChanges('de', 'magazine', [SitemapEntry::make('https://catchaguide.de/angelmagazin/a', '2026-12-01')]);
        $this->assertSame([], $this->client->calls);
    }

    public function test_languages_and_sections_keep_separate_state(): void
    {
        $submitter = $this->submitter();
        $submitter->submitChanges('de', 'tours', [SitemapEntry::make('https://catchaguide.de/guidings/offer/a', '1')]);
        $submitter->submitChanges('en', 'tours', [SitemapEntry::make('https://catchaguide.com/guidings/offer/a', '1')]);

        $this->assertCount(2, $this->client->calls);
        $this->assertSame('catchaguide.com', $this->client->calls[1][0]);
    }

    public function test_disabled_sends_nothing_and_dry_run_counts_without_sending_or_saving(): void
    {
        $entries = [SitemapEntry::make('https://catchaguide.de/guidings/offer/a', '1')];

        $this->assertSame('disabled', $this->submitter(enabled: false)->submitChanges('de', 'tours', $entries)['status']);

        $dryRun = $this->submitter(enabled: false)->submitChanges('de', 'tours', $entries, dryRun: true);
        $this->assertSame(['status' => 'dry_run', 'changed' => 1, 'removed' => 0, 'submitted' => 0], $dryRun);

        $this->assertSame([], $this->client->calls);
        $this->assertSame([], Storage::disk('local')->allFiles('indexnow'));
    }

    private function submitter(bool $enabled = true): IndexNowSubmitter
    {
        return new IndexNowSubmitter($this->client, $enabled);
    }
}

final class RecordingIndexNowClient implements IndexNowClientInterface
{
    /** @var list<array{0: string, 1: list<string>}> */
    public array $calls = [];

    public bool $accept = true;

    public function submit(string $host, array $urls): bool
    {
        $this->calls[] = [$host, $urls];

        return $this->accept;
    }
}
