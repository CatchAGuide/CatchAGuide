<?php

namespace Tests\Feature\Smoke;

use App\Models\Camp;
use App\Models\Guiding;
use App\Models\Trip;
use App\Services\Sitemap\SitemapContext;
use App\Services\Sitemap\SitemapEntry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use App\Http\Middleware\DDoSProtectionMiddleware;

/**
 * The public site still works, in both languages and with the CRM on: every public page without
 * route parameters, a sample of every sitemap section (tours, holidays, facets, destinations,
 * magazine), and the checkout pages of the newest bookable tour, camp, trip and voucher.
 *
 * Read-only GETs against the local database inside a transaction, as a guest.
 */
class PublicSiteSmokeTest extends TestCase
{
    use DatabaseTransactions;

    /** Pages from each sitemap file and language. */
    private const SITEMAP_SAMPLE = 6;

    /** Not pages, or pages of other areas that have their own smoke tests. */
    private const SKIP_PREFIXES = ['admin', 'backoffice', 'api', '_ignition', 'telescope', 'horizon', 'livewire', 'sanctum', 'storage', 'log-viewer', 'up'];

    private const SKIP_WORDS = ['logout', 'export', 'download', 'csv', 'pdf', 'callback', 'webhook', 'cron', 'oauth', 'auth/google', 'auth/facebook', 'auth/apple', 'login/google', 'login/facebook', 'redirect', 'sitemap', 'indexnow', 'clear', 'cache', 'test-', 'debug'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['crm.enabled' => true]);
        $this->withoutMiddleware([
            ThrottleRequests::class,
            ThrottleRequestsWithRedis::class,
            DDoSProtectionMiddleware::class,
        ]);
    }

    public function test_every_plain_public_page_opens_in_both_languages(): void
    {
        $pages = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => in_array('GET', $route->methods(), true))
            ->filter(fn (RouteDefinition $route) => ! str_contains($route->uri(), '{'))
            ->reject(fn (RouteDefinition $route) => Str::startsWith($route->uri(), self::SKIP_PREFIXES))
            ->reject(fn (RouteDefinition $route) => Str::startsWith((string) $route->getName(), ['admin.', 'backoffice.', 'api.']))
            ->reject(fn (RouteDefinition $route) => Str::contains(strtolower($route->uri()), self::SKIP_WORDS))
            ->map(fn (RouteDefinition $route) => '/'.ltrim($route->uri(), '/'))
            ->unique()
            ->values();

        $this->assertGreaterThan(40, $pages->count());
        $this->assertNoServerErrors($pages->all());
    }

    public function test_a_sample_of_every_sitemap_section_serves_in_both_languages(): void
    {
        $paths = ['en' => [], 'de' => []];
        foreach (['en', 'de'] as $lang) {
            $context = new SitemapContext('http://cag.local', $lang);
            app()->setLocale($lang);
            foreach (app()->tagged('sitemap.contributors') as $contributor) {
                $entries = $contributor->entries($context)->values();
                $sample = $entries->take(self::SITEMAP_SAMPLE)->merge($entries->take(-2))->unique(fn (SitemapEntry $e) => $e->loc);
                foreach ($sample as $entry) {
                    $paths[$lang][] = parse_url($entry->loc, PHP_URL_PATH) ?: '/';
                }
            }
        }

        $this->assertGreaterThan(30, count($paths['en']) + count($paths['de']));
        foreach ($paths as $lang => $list) {
            $this->assertNoServerErrors(array_values(array_unique($list)), $lang);
        }
    }

    public function test_checkout_pages_of_the_newest_bookable_products_open(): void
    {
        $pages = [];
        $guiding = Guiding::publiclyVisible()->latest('id')->first();
        if ($guiding) {
            $pages[] = parse_url($guiding->publicShowUrl(), PHP_URL_PATH);
            $pages[] = route('checkout.voucher.show', $guiding->slug, false);
        }
        foreach ([Camp::class => 'checkout.camp.show', Trip::class => 'checkout.trip.show'] as $model => $route) {
            $slug = $model::query()->where('status', 'active')->latest('id')->value('slug');
            if ($slug) {
                $pages[] = route($route, $slug, false);
            }
        }

        $this->assertNotEmpty($pages);
        $this->assertNoServerErrors($pages);

        if ($guiding) {
            // The tour checkout reads the chosen tour from the session.
            $response = $this->withSession(['guiding_id' => $guiding->id])->get('/checkout');
            $this->assertLessThan(500, $response->getStatusCode(), $this->describe('/checkout', $response));
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function assertNoServerErrors(array $paths, ?string $lang = null): void
    {
        $failures = [];
        foreach ($lang ? [$lang] : ['en', 'de'] as $locale) {
            foreach ($paths as $path) {
                try {
                    $response = $this->withSession(['locale' => $locale])->get($path);
                } catch (Throwable $e) {
                    $failures[] = $locale.' '.$path.' (threw '.Str::limit($e->getMessage(), 160).')';

                    continue;
                }
                if ($response->getStatusCode() >= 500) {
                    $failures[] = $locale.' '.$this->describe($path, $response);
                }
            }
        }

        $this->assertSame([], $failures, 'Public pages that fail: '.implode(' | ', $failures));
    }

    private function describe(string $path, $response): string
    {
        return $response->getStatusCode().' '.$path.($response->exception ? ' ('.Str::limit($response->exception->getMessage(), 200).')' : '');
    }
}
