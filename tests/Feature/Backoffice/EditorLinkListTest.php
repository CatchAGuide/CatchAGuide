<?php

namespace Tests\Feature\Backoffice;

use App\Contracts\Sitemap\SitemapContributorInterface;
use App\Models\Employee;
use App\Services\Backoffice\EditorLinks\EditorLinkIndex;
use App\Services\Sitemap\SitemapContext;
use App\Services\Sitemap\SitemapEntry;
use App\Services\Sitemap\SitemapXmlWriter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Our pages in the admin editor's link dialog (EditorLinkIndex → Jodit's link.list). The pages come from
 * the sitemap contributors, so only indexable, parameter-free URLs are offered.
 */
class EditorLinkListTest extends TestCase
{
    use DatabaseTransactions;

    private const BASES = ['de' => 'https://cag-de.test', 'en' => 'https://cag-en.test'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local', 'cache.default' => 'array']);
        URL::forceRootUrl('http://cag.local');
    }

    private function index(): EditorLinkIndex
    {
        return new EditorLinkIndex([$this->contributor('tours', fn (SitemapContext $c) => [
            SitemapEntry::make($c->baseUrl.'/guidings/offer/hecht-schweden', label: 'Hechtangeln in Schweden'),
        ]), $this->contributor('pages', fn (SitemapContext $c) => [
            SitemapEntry::make($c->baseUrl),
            SitemapEntry::make($c->baseUrl.'/guidings/alloffers'),
        ]), $this->contributor('facets-global', fn (SitemapContext $c) => [
            SitemapEntry::make($c->baseUrl.'/targets/%C3%A4sche', label: 'Äsche'),
        ]), $this->contributor('magazine', fn (SitemapContext $c) => [
            // Articles are written per language with their own slugs.
            SitemapEntry::make($c->baseUrl.($c->lang === 'de' ? '/angelmagazin/zander' : '/fishing-magazine/zander'),
                localized: false, label: $c->lang === 'de' ? 'Das Zanderangeln' : 'Zander fishing'),
            SitemapEntry::make($c->baseUrl.'/zander-guide', localized: false, label: 'Guide '.$c->lang),
        ])], self::BASES);
    }

    private function contributor(string $key, callable $entries): SitemapContributorInterface
    {
        return new class($key, $entries) implements SitemapContributorInterface
        {
            public function __construct(private string $key, private $entries) {}

            public function key(): string { return $this->key; }

            public function fileName(string $lang): string { return '/x-'.$lang.'.xml'; }

            public function entries(SitemapContext $context): Collection { return collect(($this->entries)($context)); }
        };
    }

    public function test_shared_pages_are_linked_by_path_and_single_site_pages_by_full_address(): void
    {
        $links = collect($this->index()->links('de'))->keyBy('url');

        $this->assertSame('Hechtangeln in Schweden', $links['/guidings/offer/hecht-schweden']['text']);
        $this->assertSame('Tour', $links['/guidings/offer/hecht-schweden']['description']);
        $this->assertSame('Zielfisch', $links['/targets/%C3%A4sche']['description']);
        $this->assertSame('Startseite', $links['/']['text']);
        $this->assertSame('Alle Angeltouren', $links['/guidings/alloffers']['text']);
        $this->assertSame('Kontakt', $links['/contact']['text']);

        // Both magazines are offered, each with its own domain; shared pages appear once.
        $this->assertSame('Das Zanderangeln', $links['https://cag-de.test/angelmagazin/zander']['text']);
        $this->assertSame('Magazin · cag-de.test', $links['https://cag-de.test/angelmagazin/zander']['description']);
        $this->assertSame('Zander fishing', $links['https://cag-en.test/fishing-magazine/zander']['text']);
        $this->assertSame('Ratgeber · cag-en.test', $links['https://cag-en.test/zander-guide']['description']);
        $this->assertSame(1, collect($this->index()->links('de'))->where('url', '/guidings/offer/hecht-schweden')->count());

        // Hubs first, products after, articles last; nothing carries a query string.
        $urls = $links->keys()->all();
        $this->assertLessThan(array_search('/guidings/offer/hecht-schweden', $urls, true), array_search('/', $urls, true));
        $this->assertLessThan(array_search('https://cag-de.test/angelmagazin/zander', $urls, true), array_search('/guidings/offer/hecht-schweden', $urls, true));
        foreach ($urls as $url) {
            $this->assertStringNotContainsString('?', $url);
        }
    }

    public function test_labels_follow_the_admin_language(): void
    {
        $links = collect($this->index()->links('en'))->keyBy('url');

        $this->assertSame('Home page', $links['/']['text']);
        $this->assertSame('Target fish', $links['/targets/%C3%A4sche']['description']);
        $this->assertSame('Magazine · cag-de.test', $links['https://cag-de.test/angelmagazin/zander']['description']);
    }

    public function test_the_endpoint_serves_the_list_in_both_shells_to_staff_only(): void
    {
        $this->app->instance(EditorLinkIndex::class, $this->index());

        $this->get('/backoffice/editor/links', ['Accept' => 'application/json'])->assertUnauthorized();

        $this->actingAs(Employee::factory()->create(['name' => 'Links '.Str::random(6)]), 'employees');
        foreach (['backoffice', 'admin'] as $shell) {
            $response = $this->get("/{$shell}/editor/links", ['Accept' => 'application/json'])->assertOk();
            $this->assertContains('/guidings/offer/hecht-schweden', array_column($response->json('items'), 'url'));
            $this->assertSame(['text', 'url', 'description'], array_keys($response->json('items.0')));
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        }

        $this->get('/backoffice/faq/create/home')->assertOk()
            ->assertSee('data-links-url="http://cag.local/backoffice/editor/links"', false);
    }

    public function test_labels_are_not_written_to_the_sitemap(): void
    {
        Storage::fake('sitemaps');

        app(SitemapXmlWriter::class)->writeUrlset('/x.xml', collect([
            SitemapEntry::make('https://cag-de.test/targets/hecht', label: 'Hecht')->withAlternates([]),
        ]));

        $xml = Storage::disk('sitemaps')->get('/x.xml');
        $this->assertStringContainsString('<loc>https://cag-de.test/targets/hecht</loc>', $xml);
        $this->assertStringNotContainsString('Hecht<', $xml);
        $this->assertSame('Hecht', SitemapEntry::make('x', label: 'Hecht')->withAlternates(['de' => 'x'])->label);
    }
}
