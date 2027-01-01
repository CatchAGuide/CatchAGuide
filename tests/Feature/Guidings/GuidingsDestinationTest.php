<?php

namespace Tests\Feature\Guidings;

use App\Domain\CategoryPage\CategoryPageEntityType;
use App\Domain\CategoryPage\CategoryPageScope;
use App\Domain\Offers\OfferListingFilter;
use App\Domain\Offers\ViewModels\OfferCatalogViewModel;
use App\Enums\GuideStatus;
use App\Models\CategoryEntity;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\Language;
use App\Models\User;
use App\Services\Offers\OfferCatalogPageService;
use App\Services\Seo\CatalogInventoryGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use App\Http\Middleware\DDoSProtectionMiddleware;

class GuidingsDestinationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        Cache::forget('guiding_category_availability_v1');

        $this->withoutMiddleware([
            ThrottleRequests::class,
            DDoSProtectionMiddleware::class,
        ]);

        // These tests cover page rendering; the inventory gate has its own tests
        // (CatalogInventoryGateTest, GeoPageInventoryGateTest).
        $gate = Mockery::mock(CatalogInventoryGate::class);
        $gate->shouldReceive('guidingDestinationIndexable', 'destinationIndexable', 'vacationCountryIndexable')->andReturn(true);
        $this->app->instance(CatalogInventoryGate::class, $gate);
    }

    private function createTour(array $overrides = []): Guiding
    {
        $user = User::factory()->create([
            'is_guide' => 1,
            'guide_status' => GuideStatus::VERIFIED,
        ]);

        $guiding = new Guiding();
        $guiding->forceFill(array_merge([
            'title' => 'Destination Tour '.uniqid(),
            'slug' => 'destination-tour-'.uniqid(),
            'location' => 'Somewhere',
            'status' => 1,
            'max_guests' => 4,
            'duration' => 4,
            'fishing_type_id' => FishingType::query()->value('id'),
            'user_id' => $user->id,
        ], $overrides))->save();

        return $guiding;
    }

    private function createCountry(string $slugPrefix): CategoryEntity
    {
        return CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Spanien',
            'slug' => $slugPrefix.'-'.uniqid(),
            'countrycode' => 'ES',
            'filters' => [
                'place' => 'Spain',
                'placeLat' => '40.4',
                'placeLng' => '-3.7',
                'country' => 'Spain',
            ],
        ]);
    }

    public function test_guidings_destination_uses_tours_content_not_global(): void
    {
        $country = $this->createCountry('spanien-tours');

        Language::query()->create([
            'source_id' => (string) $country->id,
            'type' => CategoryPageEntityType::GEO_COUNTRY,
            'scope' => CategoryPageScope::GLOBAL,
            'language' => app()->getLocale(),
            'title' => 'Global Spain Title',
            'sub_title' => 'Global subtitle',
            'introduction' => 'Global intro',
            'content' => 'Global body',
            'faq_title' => '',
        ]);

        Language::query()->create([
            'source_id' => (string) $country->id,
            'type' => CategoryPageEntityType::GEO_COUNTRY,
            'scope' => CategoryPageScope::TOURS,
            'language' => app()->getLocale(),
            'title' => 'Tours Spain Guidings Title',
            'sub_title' => 'Tours subtitle',
            'introduction' => 'Tours intro',
            'content' => 'Tours body',
            'faq_title' => '',
        ]);

        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', ['country' => $country->slug]),
        ));

        $response = $this->get(route('guidings.destination', ['country' => $country->slug]));

        $response->assertOk();
        $response->assertSee('Tours Spain Guidings Title', false);
        $response->assertDontSee('Global Spain Title', false);
        $response->assertSee('name="type"', false);
        $response->assertSee('value="tour"', false);
        $response->assertSee('cag-site-nav--overlay', false);
        $response->assertDontSee('hero-tour.webp', false);
        $response->assertSee('data-category-header-shell', false);
        $response->assertSee('offers-page-header__hero', false);
        $response->assertSee('categoryHeroSearchPlace', false);
        $response->assertSee('data-offers-persons-stepper', false);
        $response->assertSee('action="'.url('/guidings/alloffers').'"', false);
        $response->assertDontSee('action="'.url('/offers').'"', false);
        $response->assertDontSee('guidings-page-header__segment--fish', false);
        $response->assertDontSee('navbar-custom short-header long-header', false);
        $this->assertBreadcrumbLinksInOrder($response->getContent(), [
            route('welcome'),
            route('guidings.landing'),
        ]);
        $this->assertStringContainsString(
            __('homepage.filter-fishing-near-me'),
            $this->breadcrumbHtml($response->getContent())
        );
    }

    public function test_guidings_destination_shows_gift_voucher_row_after_listing(): void
    {
        $country = $this->createCountry('spanien-voucher-row');

        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', ['country' => $country->slug]),
        ));

        $response = $this->get(route('guidings.destination', ['country' => $country->slug]));

        $response->assertOk();
        $response->assertSeeInOrder([
            'offers-catalog-page',
            'data-analytics-section="voucher-promo-row"',
        ], false);
        $response->assertSee('href="'.route('guidings.voucher').'"', false);
        $response->assertDontSee('voucher-promo-banner', false);
    }

    public function test_guidings_destination_country_shows_country_switch_dropdown_targeting_guidings_pages(): void
    {
        $country = $this->createCountry('spanien-country-switch');

        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', ['country' => $country->slug]),
        ));

        $response = $this->get(route('guidings.destination', ['country' => $country->slug]));

        $response->assertOk();
        $response->assertSee('data-offers-region-redirect', false);
        $response->assertSee(
            'value="'.route('guidings.destination', ['country' => $country->slug]).'"',
            false
        );
        $response->assertSee('value="'.route('guidings.index').'"', false);
    }

    public function test_guidings_country_still_renders_region_and_city_carousels(): void
    {
        $country = $this->createCountry('spanien-geo-carousel');
        $region = CategoryEntity::regions()->create([
            'type' => 'region',
            'country_id' => $country->id,
            'name' => 'Guidings Region '.$country->slug,
            'slug' => 'guidings-region-'.$country->slug,
        ]);
        CategoryEntity::cities()->create([
            'type' => 'city',
            'country_id' => $country->id,
            'region_id' => $region->id,
            'name' => 'Guidings City '.$country->slug,
            'slug' => 'guidings-city-'.$country->slug,
        ]);

        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', ['country' => $country->slug]),
        ));

        $response = $this->get(route('guidings.destination', ['country' => $country->slug]));

        $response->assertOk();
        $response->assertSee(__('destination.all_region'), false);
        $response->assertSee(__('destination.all_cities'), false);
        $response->assertSee(__('destination.regions_subtitle'), false);
        $response->assertSee(__('destination.cities_subtitle'), false);
        $response->assertSee($region->name, false);
        $response->assertSee('Guidings City '.$country->slug, false);
        $response->assertSee('cag-home-species__card', false);
        $response->assertDontSee(__('destination.geo_explore'), false);
        $response->assertDontSee('cag-home-species__cta', false);
        $response->assertSee('cag-dest-geo-rail', false);
        $response->assertSee('data-species-spotlight', false);
        $response->assertSee("speciesViewport.addEventListener('mouseenter'", false);
        $response->assertSee('hoverPaused = true', false);
        $response->assertSee("speciesViewport.addEventListener('touchstart', pauseForInteract", false);
        $response->assertSee('scheduleInteractResume(2000)', false);
        $response->assertSeeInOrder([
            'cag-dest-intro',
            'data-geo-rail="regions"',
            'data-geo-rail="cities"',
            'cag-dest-catalog-break',
            'offers-catalog-page',
        ], false);
        $response->assertDontSee('id="carousel-regions"', false);
        $response->assertDontSee('id="carousel-cities"', false);
        $response->assertDontSee('data-offers-place', false);
        $response->assertDontSee('class="offers-catalog__context', false);
        $response->assertSee(route('guidings.destination', [
            'country' => $country->slug,
            'region' => $region->slug,
        ], false), false);
    }

    /**
     * Regions below the inventory gate (fewer than three tours) render noindex and drop out of
     * the country page's region rail — linking a noindexed page from the hub would keep feeding
     * it to crawlers (see CLAUDE.md's "SEO / catalog page conventions").
     */
    public function test_gated_region_is_noindexed_and_left_out_of_the_country_rail(): void
    {
        $country = $this->createCountry('spanien-gate');
        $busy = CategoryEntity::regions()->create([
            'type' => 'region', 'country_id' => $country->id,
            'name' => 'Busy Region '.$country->slug, 'slug' => 'busy-'.$country->slug,
        ]);
        $thin = CategoryEntity::regions()->create([
            'type' => 'region', 'country_id' => $country->id,
            'name' => 'Thin Region '.$country->slug, 'slug' => 'thin-'.$country->slug,
        ]);

        $gate = Mockery::mock(CatalogInventoryGate::class);
        $gate->shouldReceive('guidingDestinationIndexable')->andReturnUsing(
            fn (CategoryEntity $c, ?CategoryEntity $region = null, ?CategoryEntity $city = null) => $city === null
                && ($region === null || $region->is($busy))
        );
        $this->app->instance(CatalogInventoryGate::class, $gate);
        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', ['country' => $country->slug]),
        ));

        $countryPage = $this->get(route('guidings.destination', ['country' => $country->slug]));
        $countryPage->assertOk();
        $countryPage->assertSee('<meta name="robots" content="INDEX,FOLLOW" >', false);
        $countryPage->assertSee($busy->name, false);
        $countryPage->assertDontSee($thin->name, false);

        $thinPage = $this->get(route('guidings.destination', ['country' => $country->slug, 'region' => $thin->slug]));
        $thinPage->assertOk();
        $thinPage->assertSee('<meta name="robots" content="NOINDEX, FOLLOW" />', false);

        $busyPage = $this->get(route('guidings.destination', ['country' => $country->slug, 'region' => $busy->slug]));
        $busyPage->assertOk();
        $busyPage->assertDontSee('NOINDEX', false);
    }

    public function test_guidings_region_renders_compact_city_rail(): void
    {
        $country = $this->createCountry('spanien-region-geo');
        $region = CategoryEntity::regions()->create([
            'type' => 'region',
            'country_id' => $country->id,
            'name' => 'Catalonia',
            'slug' => 'catalonia-geo-'.$country->slug,
            'filters' => [
                'place' => 'Catalonia',
                'placeLat' => '41.3',
                'placeLng' => '2.1',
            ],
        ]);
        $city = CategoryEntity::cities()->create([
            'type' => 'city',
            'country_id' => $country->id,
            'region_id' => $region->id,
            'name' => 'Barcelona',
            'slug' => 'barcelona-geo-'.$country->slug,
        ]);

        Language::query()->create([
            'source_id' => (string) $region->id,
            'type' => CategoryPageEntityType::GEO_REGION,
            'scope' => CategoryPageScope::TOURS,
            'language' => app()->getLocale(),
            'title' => 'Tours Catalonia Geo Title',
            'sub_title' => 'Region subtitle',
            'introduction' => 'Region intro',
            'content' => 'Region body',
            'faq_title' => '',
        ]);

        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', [
                'country' => $country->slug,
                'region' => $region->slug,
            ]),
        ));

        $response = $this->get(route('guidings.destination', [
            'country' => $country->slug,
            'region' => $region->slug,
        ]));

        $response->assertOk();
        $response->assertDontSee(__('destination.all_region'), false);
        $response->assertSee(__('destination.all_cities'), false);
        $response->assertSee($city->name, false);
        $response->assertSee('data-geo-rail="cities"', false);
        $response->assertSeeInOrder([
            'data-geo-rail="cities"',
            'cag-dest-catalog-break',
            'offers-catalog-page',
        ], false);
        $response->assertDontSee('data-geo-rail="regions"', false);
        $response->assertSee(route('guidings.destination', [
            'country' => $country->slug,
            'region' => $region->slug,
            'city' => $city->slug,
        ], false), false);
    }

    public function test_guidings_city_renders_sibling_city_rail(): void
    {
        $country = $this->createCountry('spanien-city-geo');
        $region = CategoryEntity::regions()->create([
            'type' => 'region',
            'country_id' => $country->id,
            'name' => 'Catalonia',
            'slug' => 'catalonia-city-'.$country->slug,
        ]);
        $city = CategoryEntity::cities()->create([
            'type' => 'city',
            'country_id' => $country->id,
            'region_id' => $region->id,
            'name' => 'Barcelona',
            'slug' => 'barcelona-city-'.$country->slug,
        ]);
        $sibling = CategoryEntity::cities()->create([
            'type' => 'city',
            'country_id' => $country->id,
            'region_id' => $region->id,
            'name' => 'Girona',
            'slug' => 'girona-city-'.$country->slug,
        ]);

        Language::query()->create([
            'source_id' => (string) $city->id,
            'type' => CategoryPageEntityType::GEO_CITY,
            'scope' => CategoryPageScope::TOURS,
            'language' => app()->getLocale(),
            'title' => 'Tours Barcelona Geo Title',
            'sub_title' => 'City subtitle',
            'introduction' => 'City intro',
            'content' => 'City body',
            'faq_title' => '',
        ]);

        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', [
                'country' => $country->slug,
                'region' => $region->slug,
                'city' => $city->slug,
            ]),
        ));

        $response = $this->get(route('guidings.destination', [
            'country' => $country->slug,
            'region' => $region->slug,
            'city' => $city->slug,
        ]));

        $response->assertOk();
        $response->assertDontSee(__('destination.all_region'), false);
        $response->assertSee(__('destination.all_cities'), false);
        $response->assertSee($sibling->name, false);
        $response->assertSee('data-geo-rail="cities"', false);
        $response->assertSeeInOrder([
            'data-geo-rail="cities"',
            'cag-dest-catalog-break',
        ], false);
        $response->assertSee(route('guidings.destination', [
            'country' => $country->slug,
            'region' => $region->slug,
            'city' => $sibling->slug,
        ], false), false);
    }

    public function test_guidings_destination_region_resolves_under_country(): void
    {
        $country = $this->createCountry('spanien-region');
        $region = CategoryEntity::regions()->create([
            'type' => 'region',
            'country_id' => $country->id,
            'name' => 'Catalonia',
            'slug' => 'catalonia-'.uniqid(),
            'filters' => [
                'place' => 'Catalonia',
                'placeLat' => '41.3',
                'placeLng' => '2.1',
            ],
        ]);

        Language::query()->create([
            'source_id' => (string) $region->id,
            'type' => CategoryPageEntityType::GEO_REGION,
            'scope' => CategoryPageScope::TOURS,
            'language' => app()->getLocale(),
            'title' => 'Tours Catalonia Title',
            'sub_title' => 'Region subtitle',
            'introduction' => 'Region intro',
            'content' => 'Region body',
            'faq_title' => '',
        ]);

        $this->bindToursCatalog(fn () => $this->viewModel(
            catalogUrl: route('guidings.destination', [
                'country' => $country->slug,
                'region' => $region->slug,
            ]),
        ));

        $response = $this->get(route('guidings.destination', [
            'country' => $country->slug,
            'region' => $region->slug,
        ]));

        $response->assertOk();
        $response->assertSee('Tours Catalonia Title', false);
    }

    public function test_guidings_destination_redirects_uppercase_umlaut_slug_to_canonical(): void
    {
        $response = $this->get('/guidings/'.rawurlencode('Österreich'));

        $response->assertRedirect(route('guidings.destination', ['country' => 'österreich']));
        $response->assertStatus(301);
    }

    public function test_guidings_destination_redirect_preserves_region_and_city(): void
    {
        $response = $this->get('/guidings/'.rawurlencode('Österreich').'/tirol/innsbruck');

        $response->assertRedirect(route('guidings.destination', [
            'country' => 'österreich',
            'region' => 'tirol',
            'city' => 'innsbruck',
        ]));
    }

    public function test_numeric_guiding_show_route_still_wins_over_destination(): void
    {
        $this->assertSame(
            'guidings/offer/{slug}',
            app('router')->getRoutes()->getByName('guidings.show')->uri()
        );
        $this->assertSame(
            'guidings/{id}/{slug}',
            app('router')->getRoutes()->getByName('guidings.show.legacy')->uri()
        );
        $this->assertSame(
            'guidings/{country}/{region?}/{city?}',
            app('router')->getRoutes()->getByName('guidings.destination')->uri()
        );
        $this->assertSame(
            'guidings/countries',
            app('router')->getRoutes()->getByName('guidings.countries')->uri()
        );
        $this->assertSame(
            'guidings',
            app('router')->getRoutes()->getByName('guidings.landing')->uri()
        );
        $this->assertSame(
            'guidings/alloffers',
            app('router')->getRoutes()->getByName('guidings.index')->uri()
        );
    }

    public function test_guidings_countries_index_links_to_guidings_destination(): void
    {
        $country = $this->createCountry('spanien-countries');

        $response = $this->get(route('guidings.countries'));

        $response->assertOk();
        $response->assertViewIs('pages.countries.index');
        $response->assertViewHas('destination_route', 'guidings.destination');
        $response->assertSee(route('guidings.destination', ['country' => $country->slug], false), false);
        $response->assertDontSee(route('destination.country', ['country' => $country->slug], false), false);
        $response->assertSee('cag-site-nav--overlay', false);
        $response->assertDontSee('hero-tour.webp', false);
        $response->assertSee('data-category-header-shell', false);
        $response->assertSee('offers-page-header__hero', false);
        $response->assertDontSee('navbar-custom short-header long-header', false);
        $response->assertDontSee('guidings-page-header__segment--fish', false);
        $this->assertBreadcrumbLinksInOrder($response->getContent(), [
            route('welcome'),
            route('guidings.landing'),
        ]);
        $this->assertStringContainsString(
            __('homepage.filter-fishing-near-me'),
            $this->breadcrumbHtml($response->getContent())
        );
    }

    public function test_guidings_countries_is_not_captured_as_destination_country(): void
    {
        $response = $this->get('/guidings/countries');

        $response->assertOk();
        $response->assertViewIs('pages.countries.index');
    }

    public function test_guidings_countries_index_excludes_country_without_any_tours(): void
    {
        $marker = 'zedonia-'.uniqid();
        $country = CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Zedonia',
            'slug' => $marker,
            'countrycode' => '',
        ]);

        $response = $this->get(route('guidings.countries'));

        $response->assertOk();
        $response->assertDontSee(route('guidings.destination', ['country' => $country->slug], false), false);
    }

    public function test_guidings_countries_index_includes_country_with_a_tour(): void
    {
        $marker = 'yedonia-'.uniqid();
        $country = CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Yedonia',
            'slug' => $marker,
            'countrycode' => '',
        ]);

        $this->createTour(['country' => $marker]);
        Cache::forget('guiding_category_availability_v1');

        $response = $this->get(route('guidings.countries'));

        $response->assertOk();
        $response->assertSee(route('guidings.destination', ['country' => $country->slug], false), false);
    }

    private function bindToursCatalog(callable $factory): void
    {
        $mock = Mockery::mock(OfferCatalogPageService::class);
        $mock->shouldReceive('buildForToursDestination')->andReturnUsing($factory);
        $this->app->instance(OfferCatalogPageService::class, $mock);
    }

    private function viewModel(?string $catalogUrl = null): OfferCatalogViewModel
    {
        $filter = OfferListingFilter::fromRequest([
            'type' => 'tour',
            'country' => 'spanien',
            'place' => 'Spain',
            'placeLat' => '40.4',
            'placeLng' => '-3.7',
        ]);

        $paginator = new LengthAwarePaginator([], 0, 9, 1, [
            'path' => $catalogUrl ?? route('guidings.index'),
        ]);

        return new OfferCatalogViewModel(
            filter: $filter,
            listings: $paginator,
            cards: collect(),
            toursTotal: 0,
            tripsTotal: 0,
            campsTotal: 0,
            listingsTotal: 0,
            speciesOptions: collect(),
            countries: collect(),
            methodOptions: collect(),
            waterOptions: collect(),
            tourDurationOptions: collect(),
            tripDurationOptions: collect(),
            accommodationTypeOptions: collect(),
            faq: collect(),
            mapMarkers: [],
            suggestedCards: collect(),
            catalogUrl: $catalogUrl,
            lockDestinationScope: true,
            lockTourScope: true,
        );
    }

    private function breadcrumbHtml(string $html): string
    {
        $this->assertTrue(
            (bool) preg_match('/<nav[^>]*aria-label="Breadcrumb"[^>]*>(.*?)<\/nav>/s', $html, $matches),
            'Expected a breadcrumb nav on the page'
        );

        return $matches[1];
    }

    /**
     * @param  list<string>  $hrefs
     */
    private function assertBreadcrumbLinksInOrder(string $html, array $hrefs): void
    {
        $crumbs = $this->breadcrumbHtml($html);
        $lastPos = -1;

        foreach ($hrefs as $href) {
            $needle = 'href="'.$href.'"';
            $pos = strpos($crumbs, $needle);
            $this->assertNotFalse($pos, 'Expected breadcrumb link '.$href);
            $this->assertGreaterThan($lastPos, $pos, 'Breadcrumb order is wrong for '.$href);
            $lastPos = $pos;
        }
    }
}
