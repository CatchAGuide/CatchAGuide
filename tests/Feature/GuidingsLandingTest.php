<?php

namespace Tests\Feature;

use App\Domain\CategoryPage\CategoryPageScope;
use App\Services\Homepage\HomepageCountrySelector;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;

class GuidingsLandingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');

        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_guidings_landing_renders_former_homepage(): void
    {
        $response = $this->get(route('guidings.landing'));

        $response->assertOk();
        $response->assertViewIs('pages.newhome-latest');
        $response->assertViewHas('featuredCountries');
        $response->assertViewHas('methods');
        $response->assertViewHas('targetSpecies');
    }

    public function test_guidings_landing_shows_header_search_and_category_nav(): void
    {
        $response = $this->get(route('guidings.landing'));

        $response->assertOk();
        $response->assertSee('cag-site-nav--overlay', false);
        $response->assertDontSee('hero-tour.webp', false);
        $response->assertSee('data-category-header-shell', false);
        $response->assertSee('data-category-header-search', false);
        $response->assertSee('categoryHeroSearchPlace', false);
        $response->assertSee('action="'.url('/guidings/alloffers').'"', false);
        $response->assertDontSee('action="'.url('/offers').'"', false);
        $response->assertSee(__('homepage.filter-fishing-near-me'), false);
        $response->assertSee(__('homepage.header-vacations'), false);
        $response->assertSee(__('homepage.header-title'), false);
        $response->assertDontSee('floating-search-container', false);
        $response->assertDontSee('navbar-custom short-header long-header', false);
    }

    public function test_guidings_landing_shows_gift_voucher_banner(): void
    {
        $response = $this->get(route('guidings.landing'));

        $response->assertOk();
        $response->assertSee('data-analytics-section="voucher-promo-banner"', false);
        $response->assertSee('href="'.route('guidings.voucher').'"', false);
    }

    public function test_guidings_landing_is_not_captured_by_slug_redirect(): void
    {
        $response = $this->get('/guidings');

        $response->assertOk();
        $response->assertViewIs('pages.newhome-latest');
    }

    public function test_legacy_guidings_landing_paths_redirect_permanently(): void
    {
        $this->get('/guidings/l')->assertRedirect('/guidings')->assertStatus(301);
        $this->get('/guidings/landing')->assertRedirect('/guidings')->assertStatus(301);
    }

    public function test_guidings_landing_country_carousel_uses_guidings_destination_routes(): void
    {
        $countries = Mockery::mock(HomepageCountrySelector::class);
        $countries->shouldReceive('featured')->once()->with(null, CategoryPageScope::TOURS)->andReturn(collect([
            [
                'slug' => 'deutschland',
                'name' => 'Germany',
                'thumbnail' => '/assets/images/300x300.png',
                'countrycode' => 'DE',
            ],
            [
                'slug' => 'spanien',
                'name' => 'Spain',
                'thumbnail' => '/assets/images/300x300.png',
                'countrycode' => 'ES',
            ],
            [
                'slug' => 'dänemark',
                'name' => 'Denmark',
                'thumbnail' => '/assets/images/300x300.png',
                'countrycode' => 'DK',
            ],
        ]));
        $countries->shouldReceive('totalCount')->andReturn(3);
        $this->app->instance(HomepageCountrySelector::class, $countries);

        $response = $this->get(route('guidings.landing'));

        $response->assertOk();
        $response->assertSee('data-dest-rail', false);
        $response->assertSee('cag-home-destinations', false);
        $response->assertSee(route('guidings.destination', ['country' => 'deutschland'], false), false);
        $response->assertSee(route('guidings.destination', ['country' => 'spanien'], false), false);
        $response->assertSee(route('guidings.destination', ['country' => 'dänemark'], false), false);
        $response->assertSee('Germany', false);
        $response->assertSee('fi fi-de', false);
        $response->assertSee('fi fi-es', false);
        $response->assertSee('fi fi-dk', false);
        $response->assertDontSee('from €90 / Person', false);
        $response->assertDontSee('cag-home-destinations__price', false);
        $response->assertDontSee(__('homepage.countries_all'), false);
        // "See all" leads to the tours country hub, not the cross-type /destination page.
        $response->assertSee(route('guidings.countries', [], false), false);
        $response->assertSee(__('homepage.landing_destinations_see_all'), false);
        $response->assertDontSee('/destination/deutschland', false);
        $response->assertDontSee('/guidings/Denmark', false);
        $response->assertDontSee('href="'.route('destination', [], false).'"', false);
        $response->assertSee(route('guidings.methods', [], false), false);
        $response->assertDontSee(route('category.types', ['type' => 'methods'], false), false);
        $response->assertSee(route('guidings.targets.index'), false);
        // The footer links the cross-type /targets hub on purpose; the landing's own rails must not.
        $body = explode('<footer class="site-footer', (string) $response->getContent())[0];
        $this->assertStringNotContainsString('href="'.route('targets.index').'"', $body);
        $response->assertDontSee(route('category.types', ['type' => 'targets'], false), false);
    }
}
