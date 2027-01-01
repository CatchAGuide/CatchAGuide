<?php

namespace Tests\Feature\Category;

use App\Domain\CategoryPage\CategoryPageEntityType;
use App\Domain\CategoryPage\CategoryPageScope;
use App\Domain\Offers\OfferListingFilter;
use App\Domain\Offers\ViewModels\OfferCatalogViewModel;
use App\Enums\GuideStatus;
use App\Models\Camp;
use App\Models\CategoryPage;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\Language;
use App\Models\Target;
use App\Models\User;
use App\Services\Homepage\HomepageMixedOfferSelector;
use App\Services\Offers\OfferCatalogPageService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use App\Http\Middleware\DDoSProtectionMiddleware;

class TargetFishOffersCatalogTest extends TestCase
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
    }

    private function createTour(array $overrides = []): Guiding
    {
        $user = User::factory()->create([
            'is_guide' => 1,
            'guide_status' => GuideStatus::VERIFIED,
        ]);

        $guiding = new Guiding();
        $guiding->forceFill(array_merge([
            'title' => 'Test Tour '.uniqid(),
            'slug' => 'test-tour-'.uniqid(),
            'location' => 'Somewhere',
            'status' => 1,
            'max_guests' => 4,
            'duration' => 4,
            'fishing_type_id' => FishingType::query()->value('id'),
            'user_id' => $user->id,
        ], $overrides))->save();

        return $guiding;
    }

    private function createCamp(array $overrides = []): Camp
    {
        $user = User::factory()->create();

        $camp = new Camp();
        $camp->forceFill(array_merge([
            'title' => 'Test Camp '.uniqid(),
            'description_camp' => 'Camp desc',
            'description_area' => 'Area desc',
            'description_fishing' => 'Fishing desc',
            'location' => 'Somewhere',
            'status' => 'active',
            'user_id' => $user->id,
        ], $overrides))->save();

        return $camp;
    }

    private function createTargetFishPage(string $slugPrefix, string $scope = CategoryPageScope::GLOBAL): CategoryPage
    {
        $target = new Target();
        $target->forceFill([
            'name' => 'Hecht',
            'name_en' => 'Pike',
        ])->save();

        $page = CategoryPage::query()->create([
            'name' => 'Pike',
            'type' => 'Targets',
            'slug' => $slugPrefix.'-'.uniqid(),
            'source_id' => $target->id,
            'is_favorite' => false,
        ]);

        Language::query()->create([
            'source_id' => (string) $target->id,
            'type' => CategoryPageEntityType::TARGET_FISH,
            'scope' => $scope,
            'language' => app()->getLocale(),
            'title' => strtoupper($scope).' Pike fishing',
            'sub_title' => 'Scoped subtitle '.$scope,
            'introduction' => 'Intro text for pike category ('.$scope.').',
            'content' => 'Body content for pike ('.$scope.').',
            'faq_title' => '',
        ]);

        return $page->fresh();
    }

    public function test_target_fish_category_renders_offer_modules_for_global_scope(): void
    {
        $page = $this->createTargetFishPage('pike-offers-test');
        $this->createTour(['target_fish' => json_encode([(int) $page->source_id])]);
        Cache::forget('guiding_category_availability_v1');

        $mock = Mockery::mock(HomepageMixedOfferSelector::class);
        $mock->shouldReceive('byModuleForTargetFish')
            ->once()
            ->withArgs(fn ($speciesId) => (int) $speciesId === (int) $page->source_id)
            ->andReturn([
                'tour' => collect([$this->moduleCard('tour', 'Pike Tour')]),
                'camp' => collect([$this->moduleCard('camp', 'Pike Camp')]),
                'trip' => collect([$this->moduleCard('trip', 'Pike Trip')]),
            ]);
        $this->app->instance(HomepageMixedOfferSelector::class, $mock);

        $response = $this->get(route('targets.show', [
            'slug' => $page->slug,
        ]));

        $response->assertOk();
        $response->assertSee('GLOBAL Pike fishing', false);
        $response->assertSee('data-offer-module="tour"', false);
        $response->assertSee('data-offer-module="camp"', false);
        $response->assertSee('data-offer-module="trip"', false);
        $response->assertSee('Pike Tour', false);
        $response->assertSee('Pike Camp', false);
        $response->assertSee('Pike Trip', false);
        $response->assertDontSee('data-offers-type-filter', false);
        $response->assertDontSee('id="guidings-list"', false);
        $response->assertSee('cag-site-nav--overlay', false);
        $response->assertSee('data-category-header-shell', false);
        $response->assertSee('offers-page-header__hero', false);
        $response->assertDontSee('navbar-custom short-header long-header', false);
    }

    public function test_tours_target_fish_page_uses_tours_scope_and_locks_catalog(): void
    {
        $page = $this->createTargetFishPage('pike-tours-test', CategoryPageScope::TOURS);
        $this->createTour(['target_fish' => json_encode([(int) $page->source_id])]);
        Cache::forget('guiding_category_availability_v1');

        $this->bindTargetFishCatalog(fn () => $this->viewModel(
            type: 'tour',
            catalogUrl: route('guidings.targets', ['slug' => $page->slug]),
            speciesIds: [(int) $page->source_id],
            cards: collect([$this->card('tour', 'Pike Tour')]),
            lockTourScope: true,
        ));

        $response = $this->get(route('guidings.targets', ['slug' => $page->slug]));

        $response->assertOk();
        $response->assertSee('TOURS Pike fishing', false);
        $response->assertSee('data-offer-type="tour"', false);
        $response->assertSee('name="type"', false);
        $response->assertSee('value="tour"', false);
        $response->assertSee('cag-site-nav--overlay', false);
        $response->assertDontSee('hero-tour.webp', false);
        $response->assertSee('data-category-header-shell', false);
        $response->assertDontSee('navbar-custom short-header long-header', false);
        $response->assertSee('action="'.url('/guidings/alloffers').'"', false);
        $response->assertDontSee('action="'.url('/offers').'"', false);
        $response->assertDontSee('guidings-page-header__segment--fish', false);

        $this->assertTrue(
            (bool) preg_match('/<nav[^>]*aria-label="Breadcrumb"[^>]*>(.*?)<\/nav>/s', $response->getContent(), $matches),
            'Expected a breadcrumb nav on the guidings target fish page'
        );
        $crumbs = $matches[1];
        $homePos = strpos($crumbs, 'href="'.route('welcome').'"');
        $landingPos = strpos($crumbs, 'href="'.route('guidings.landing').'"');
        $targetsPos = strpos($crumbs, 'href="'.route('guidings.targets.index').'"');
        $this->assertNotFalse($homePos);
        $this->assertNotFalse($landingPos);
        $this->assertNotFalse($targetsPos);
        $this->assertLessThan($landingPos, $homePos);
        $this->assertLessThan($targetsPos, $landingPos);
        $this->assertStringContainsString(__('homepage.filter-fishing-near-me'), $crumbs);
        $this->assertStringContainsString(__('category.targets.breadcrumb'), $crumbs);
    }

    public function test_vacations_target_fish_page_uses_vacations_scope_and_locks_catalog(): void
    {
        $page = $this->createTargetFishPage('pike-vacations-test', CategoryPageScope::VACATIONS);
        $this->createCamp(['target_fish' => [(int) $page->source_id]]);

        $this->bindTargetFishCatalog(fn () => $this->viewModel(
            type: 'vacation',
            catalogUrl: route('vacations.targets', ['slug' => $page->slug]),
            speciesIds: [(int) $page->source_id],
            cards: collect([
                $this->card('trip', 'Pike Trip'),
                $this->card('camp', 'Pike Camp'),
            ]),
            lockVacationScope: true,
        ));

        $response = $this->get(route('vacations.targets', ['slug' => $page->slug]));

        $response->assertOk();
        $response->assertSee('VACATIONS Pike fishing', false);
        $response->assertSee('data-offer-type="trip"', false);
        $response->assertSee('name="type"', false);
        $response->assertSee('value="vacation"', false);
        $response->assertSee('cag-site-nav--overlay', false);
        $response->assertSee('data-category-header-shell', false);
        $response->assertSee('offers-page-header__hero', false);
        $response->assertDontSee('navbar-custom short-header long-header', false);
        $response->assertSee('action="'.url('/vacations').'"', false);
    }

    /**
     * Camps/trips species pages are path segments, not ?vacation= — the query form 301s to the
     * path that owns it, keeping one self-canonical URL per pillar×species.
     */
    public function test_vacation_query_param_redirects_to_pillar_path(): void
    {
        $slug = 'pike-'.uniqid();

        $this->get('/vacations/targets/'.$slug.'?vacation=camp&sortby=price-asc')
            ->assertStatus(301)
            ->assertRedirect(route('vacations.camps.targets', ['slug' => $slug, 'sortby' => 'price-asc']));

        $this->get('/vacations/camps/targets/'.$slug.'?vacation=trip')
            ->assertStatus(301)
            ->assertRedirect(route('vacations.trips.targets', ['slug' => $slug]));

        // An emptied vacation filter on a pillar path means "all vacations".
        $this->get('/vacations/trips/targets/'.$slug.'?vacation=')
            ->assertStatus(301)
            ->assertRedirect(route('vacations.targets', ['slug' => $slug]));
    }

    public function test_uppercase_species_and_method_slugs_redirect_to_lowercase(): void
    {
        $this->get('/targets/%C3%84sche')
            ->assertStatus(301)
            ->assertRedirect(route('targets.show', ['slug' => 'äsche']));
        $this->get('/vacations/camps/targets/%C3%84sche?sortby=newest')
            ->assertStatus(301)
            ->assertRedirect(route('vacations.camps.targets', ['slug' => 'äsche', 'sortby' => 'newest']));
        $this->get('/guidings/methods/Spinnfischen')
            ->assertStatus(301)
            ->assertRedirect(route('guidings.methods.show', ['slug' => 'spinnfischen']));

        $page = CategoryPage::query()->create(['name' => 'Äsche', 'type' => 'Targets', 'slug' => 'Äsche-'.uniqid(), 'source_id' => 0]);
        $this->assertSame(mb_strtolower($page->slug, 'UTF-8'), $page->fresh()->slug);
    }

    public function test_camps_species_page_locks_camp_pillar_and_toggles_to_paths(): void
    {
        $page = $this->createTargetFishPage('pike-camps-path', CategoryPageScope::VACATIONS);
        $this->createCamp(['target_fish' => [(int) $page->source_id]]);

        $mock = Mockery::mock(OfferCatalogPageService::class);
        $mock->shouldReceive('buildForTargetFish')
            ->once()
            ->withArgs(fn ($request, $speciesId, $scope, $name, $pillar, $toggleUrls) => $scope === CategoryPageScope::VACATIONS
                && $pillar === 'camp'
                && $toggleUrls['camp'] === route('vacations.camps.targets', ['slug' => $page->slug])
                && $toggleUrls['trip'] === route('vacations.trips.targets', ['slug' => $page->slug])
                && $toggleUrls['all'] === route('vacations.targets', ['slug' => $page->slug]))
            ->andReturn($this->viewModel(
                type: 'vacation',
                vacation: 'camp',
                catalogUrl: route('vacations.camps.targets', ['slug' => $page->slug]),
                speciesIds: [(int) $page->source_id],
                lockVacationScope: true,
            ));
        $this->app->instance(OfferCatalogPageService::class, $mock);

        $response = $this->get(route('vacations.camps.targets', ['slug' => $page->slug]));

        $response->assertOk();
        $response->assertSee('<link rel="canonical" href="'.route('vacations.camps.targets', ['slug' => $page->slug]).'" />', false);
        $response->assertDontSee('NOINDEX', false);
        // Its own title, distinct from /vacations/targets/{slug} and the trips page.
        $this->assertMatchesRegularExpression(
            '#<title>[^<]*'.preg_quote(trim(__('category.targets.pillar_title_camp', ['fish' => ''])), '#').'#u',
            $response->getContent()
        );
    }

    /**
     * A species with camps but no trips still renders on the trips path (the pillar toggle links
     * there) but stays out of the index.
     */
    public function test_trips_species_page_without_trips_is_noindexed(): void
    {
        $page = $this->createTargetFishPage('pike-no-trips', CategoryPageScope::VACATIONS);
        // Listings also match by species name, and the shared dev DB has real pike trips — use a
        // name nothing else carries so the trips count is genuinely zero.
        $uniqueName = 'testfisch-'.uniqid();
        Target::query()->whereKey($page->source_id)->update(['name' => $uniqueName, 'name_en' => $uniqueName]);
        $this->createCamp(['target_fish' => [(int) $page->source_id]]);

        $this->bindTargetFishCatalog(fn () => $this->viewModel(
            type: 'vacation',
            vacation: 'trip',
            catalogUrl: route('vacations.trips.targets', ['slug' => $page->slug]),
            speciesIds: [(int) $page->source_id],
            lockVacationScope: true,
        ));

        $response = $this->get(route('vacations.trips.targets', ['slug' => $page->slug]));

        $response->assertOk();
        $response->assertSee('<meta name="robots" content="NOINDEX, FOLLOW" />', false);
    }

    public function test_vacation_toggle_urls_use_path_segments_when_given(): void
    {
        $vm = $this->viewModel(
            type: 'vacation',
            catalogUrl: 'http://localhost/vacations/targets/pike',
            speciesIds: [7],
            vacationToggleBaseUrls: [
                'all' => 'http://localhost/vacations/targets/pike',
                'camp' => 'http://localhost/vacations/camps/targets/pike',
                'trip' => 'http://localhost/vacations/trips/targets/pike',
            ],
        );

        $urls = $vm->vacationToggleUrls();
        $this->assertStringStartsWith('http://localhost/vacations/camps/targets/pike', $urls['camp']);
        $this->assertStringStartsWith('http://localhost/vacations/trips/targets/pike', $urls['trip']);
        $this->assertStringNotContainsString('vacation=', $urls['camp']);
        $this->assertStringNotContainsString('type=', $urls['trip']);
        // The path already fixes the species and one guest is the default — no query copies.
        $this->assertSame('http://localhost/vacations/camps/targets/pike', $urls['camp']);
        $this->assertSame('http://localhost/vacations/trips/targets/pike', $urls['trip']);
        $this->assertSame('http://localhost/vacations/targets/pike', $urls['all']);
    }

    public function test_vacations_target_fish_page_404s_when_content_missing_for_scope(): void
    {
        $page = $this->createTargetFishPage('pike-vacations-missing', CategoryPageScope::TOURS);

        $response = $this->get(route('vacations.targets', ['slug' => $page->slug]));

        $response->assertNotFound();
    }

    public function test_build_for_target_fish_receives_route_scope(): void
    {
        $page = $this->createTargetFishPage('pike-scope-arg-test', CategoryPageScope::TOURS);
        $this->createTour(['target_fish' => json_encode([(int) $page->source_id])]);
        Cache::forget('guiding_category_availability_v1');

        $expectedSpeciesName = $page->source?->name ?? $page->name;

        $mock = Mockery::mock(OfferCatalogPageService::class);
        $mock->shouldReceive('buildForTargetFish')
            ->once()
            ->withArgs(function ($request, $speciesId, $scope, $speciesName) use ($page, $expectedSpeciesName) {
                return (int) $speciesId === (int) $page->source_id
                    && $scope === CategoryPageScope::TOURS
                    // The display name is threaded through so the species multi-select can
                    // still show this page's own species pre-selected even when its catalog
                    // Target row has no current listings (or is missing entirely).
                    && $speciesName === $expectedSpeciesName;
            })
            ->andReturn($this->viewModel(
                type: 'tour',
                catalogUrl: route('guidings.targets', ['slug' => $page->slug]),
                speciesIds: [(int) $page->source_id],
                lockTourScope: true,
            ));
        $this->app->instance(OfferCatalogPageService::class, $mock);

        $this->get(route('guidings.targets', ['slug' => $page->slug]))->assertOk();
    }

    public function test_target_fish_type_toggle_stays_on_category_url_and_keeps_species(): void
    {
        $base = 'http://localhost/targets/pike';
        $vm = $this->viewModel(
            type: 'all',
            catalogUrl: $base,
            speciesIds: [7],
        );

        $urls = $vm->typeToggleUrls();
        $this->assertStringStartsWith($base, $urls['tour']);
        $this->assertStringContainsString('type=tour', $urls['tour']);
        $this->assertStringContainsString('species%5B0%5D=7', $urls['tour']);
        $this->assertStringNotContainsString('/offers?', $urls['tour']);

        $vacationUrls = $vm->vacationToggleUrls();
        $this->assertStringStartsWith($base, $vacationUrls['trip']);
        $this->assertStringContainsString('type=vacation', $vacationUrls['trip']);
        $this->assertStringContainsString('vacation=trip', $vacationUrls['trip']);
        $this->assertStringContainsString('species%5B0%5D=7', $vacationUrls['trip']);
    }

    /**
     * @param  callable(): OfferCatalogViewModel  $factory
     */
    private function bindTargetFishCatalog(callable $factory): void
    {
        $mock = Mockery::mock(OfferCatalogPageService::class);
        $mock->shouldReceive('buildForTargetFish')->andReturnUsing($factory);
        $this->app->instance(OfferCatalogPageService::class, $mock);
    }

    /**
     * @param  list<int>  $speciesIds
     */
    private function viewModel(
        string $type = 'all',
        string $vacation = 'all',
        $cards = null,
        ?string $catalogUrl = null,
        array $speciesIds = [1],
        bool $lockTourScope = false,
        bool $lockVacationScope = false,
        ?string $place = null,
        ?float $placeLat = null,
        ?float $placeLng = null,
        array $vacationToggleBaseUrls = [],
    ): OfferCatalogViewModel {
        $cards = $cards ?? collect();
        $filter = OfferListingFilter::fromRequest(array_filter([
            'type' => $type,
            'vacation' => $vacation !== 'all' ? $vacation : null,
            'species' => $speciesIds,
            'place' => $place,
            'placeLat' => $placeLat,
            'placeLng' => $placeLng,
        ], fn ($v) => $v !== null && $v !== ''));

        $paginator = new LengthAwarePaginator(
            $cards->map(fn ($card) => ['type' => $card['type'], 'model' => null])->all(),
            $cards->count(),
            9,
            1,
            ['path' => $catalogUrl ?? route('offers.index')],
        );

        return new OfferCatalogViewModel(
            filter: $filter,
            listings: $paginator,
            cards: $cards,
            toursTotal: 1,
            tripsTotal: 1,
            campsTotal: 1,
            listingsTotal: $cards->count() ?: 3,
            speciesOptions: collect(),
            countries: collect([['slug' => 'germany', 'name' => 'Germany']]),
            methodOptions: collect(),
            waterOptions: collect(),
            tourDurationOptions: collect(),
            tripDurationOptions: collect(),
            accommodationTypeOptions: collect(),
            faq: collect(),
            mapMarkers: [],
            suggestedCards: collect(),
            catalogUrl: $catalogUrl,
            lockSpeciesScope: true,
            lockTourScope: $lockTourScope,
            lockVacationScope: $lockVacationScope,
            vacationToggleBaseUrls: $vacationToggleBaseUrls,
        );
    }

    /**
     * Shape produced by the *CardPresenter::present() methods used for
     * homepage / destination / target-fish offer module rails.
     *
     * @return array<string, mixed>
     */
    private function moduleCard(string $type, string $title): array
    {
        return [
            'type' => $type,
            'id' => crc32($title),
            'title' => $title,
            'url' => '/offers/'.$type,
            'image' => '/images/placeholder_guide.jpg',
            'gallery_images' => ['/images/placeholder_guide.jpg'],
            'badge' => ucfirst($type),
            'badge_class' => $type,
            'location' => 'Test Location',
            'price_amount' => '€100',
            'price_unit' => 'person',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(string $type, string $title): array
    {
        return [
            'type' => $type,
            'id' => crc32($title),
            'title' => $title,
            'url' => '/offers/'.$type,
            'image' => '/images/placeholder_guide.jpg',
            'gallery_images' => ['/images/placeholder_guide.jpg'],
            'badge' => ucfirst($type === 'tour' ? 'Tour' : $type),
            'badge_class' => $type,
            'location' => 'Test Location',
            'listing_price_display' => '€100',
            'listing_price_prefix' => 'from',
            'listing_price_suffix' => '/ person',
            'listing_cta' => 'View',
            'cta' => 'View',
            'target_fish_tags' => ['Pike'],
            'target_fish_tags_extra' => 0,
            'listing_included' => ['Rod & reel'],
            'duration_label' => '8 Hours',
            'guests_label' => 'Max 4 Personen',
            'water_label' => 'Lake',
            'boat_label' => 'Boat',
            'rating' => 9.5,
            'review_count' => 2,
        ];
    }
}
