<?php

namespace Tests\Feature\Vacation;

use App\Domain\CategoryPage\CategoryPageEntityType;
use App\Domain\CategoryPage\CategoryPageScope;
use App\Models\CategoryEntity;
use App\Models\Language;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use App\Http\Middleware\DDoSProtectionMiddleware;

class VacationCountryCategorySourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        app()->setLocale('en');

        $this->withoutMiddleware([
            ThrottleRequests::class,
            DDoSProtectionMiddleware::class,
        ]);
    }

    public function test_country_page_uses_vacations_category_title_not_tours(): void
    {
        $slug = 'test-vac-cms-'.uniqid();
        $country = CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Vacationland',
            'slug' => $slug,
            'countrycode' => '',
        ]);

        Language::query()->create([
            'source_id' => (string) $country->id,
            'type' => CategoryPageEntityType::GEO_COUNTRY,
            'scope' => CategoryPageScope::TOURS,
            'language' => 'en',
            'title' => 'Fishing in Vacationland – the best tours, waters & seasons',
            'sub_title' => 'All information about fishing in Vacationland',
            'introduction' => 'Tours intro',
            'content' => 'Tours body',
            'faq_title' => '',
        ]);

        Language::query()->create([
            'source_id' => (string) $country->id,
            'type' => CategoryPageEntityType::GEO_COUNTRY,
            'scope' => CategoryPageScope::VACATIONS,
            'language' => 'en',
            'title' => 'Fishing vacation in Vacationland',
            'sub_title' => 'Camps and trips in Vacationland',
            'introduction' => 'Vacation intro',
            'content' => 'Vacation body',
            'faq_title' => '',
        ]);

        // The search dropdown only lists countries with at least one active camp or trip.
        Trip::query()->create([
            'title' => 'Trip '.$slug,
            'slug' => $slug.'-trip',
            'location' => 'Somewhere',
            'country' => $slug,
            'status' => 'active',
            'user_id' => User::factory()->create()->id,
        ]);

        $response = $this->get(route('vacations.country', $slug));

        $response->assertOk();
        $response->assertSeeText('Fishing vacation in Vacationland');
        $response->assertSeeText('Camps and trips in Vacationland');
        $response->assertDontSeeText('the best tours, waters & seasons');
        $response->assertSee('value="'.$slug.'"', false);
    }

    public function test_country_page_without_vacations_cms_does_not_fall_back_to_tours_title(): void
    {
        $slug = 'test-vac-legacy-'.uniqid();
        $country = CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Toursonlyland',
            'slug' => $slug,
            'countrycode' => '',
        ]);

        Language::query()->create([
            'source_id' => (string) $country->id,
            'type' => CategoryPageEntityType::GEO_COUNTRY,
            'scope' => CategoryPageScope::TOURS,
            'language' => 'en',
            'title' => 'Fishing in Toursonlyland – the best tours, waters & seasons',
            'sub_title' => 'All information about fishing in Toursonlyland',
            'introduction' => 'Tours intro',
            'content' => 'Tours body',
            'faq_title' => '',
        ]);

        $response = $this->get(route('vacations.country', $slug));

        $response->assertOk();
        $response->assertDontSeeText('the best tours, waters & seasons');
        $response->assertSeeText(__('vacations.country_listing_title', ['country' => 'Toursonlyland']));
    }

    public function test_country_page_without_vacations_cms_still_has_a_meta_description(): void
    {
        $slug = 'test-vac-nometa-'.uniqid();
        CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Nocopyland',
            'slug' => $slug,
            'countrycode' => '',
        ]);

        $response = $this->get(route('vacations.country', $slug));

        $response->assertOk();
        $response->assertSee(
            '<meta name="description" content="'.e(__('vacations.country_meta_description', ['country' => 'Nocopyland'])).'"',
            false
        );
    }

    public function test_default_country_title_does_not_repeat_the_section_name(): void
    {
        $slug = 'test-vac-title-'.uniqid();
        CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Titleland',
            'slug' => $slug,
            'countrycode' => '',
        ]);

        foreach (['en', 'de'] as $locale) {
            app()->setLocale($locale);
            $listingTitle = __('vacations.country_listing_title', ['country' => 'Titleland']);
            $suffix = ' — '.__('vacations.hub_breadcrumb');

            $html = $this->get(route('vacations.country', $slug))->assertOk()->getContent();

            preg_match('/<title>(.*?)<\/title>/s', $html, $match);
            $this->assertStringContainsString(e($listingTitle), $match[1] ?? '', $locale);
            $this->assertStringNotContainsString($suffix, html_entity_decode($match[1] ?? ''), $locale);
        }
    }

    public function test_cms_country_title_without_the_section_name_keeps_the_suffix(): void
    {
        $slug = 'test-vac-cmstitle-'.uniqid();
        $country = CategoryEntity::countries()->create([
            'type' => 'country',
            'name' => 'Suffixland',
            'slug' => $slug,
            'countrycode' => '',
        ]);

        Language::query()->create([
            'source_id' => (string) $country->id,
            'type' => CategoryPageEntityType::GEO_COUNTRY,
            'scope' => CategoryPageScope::VACATIONS,
            'language' => 'en',
            'title' => 'Lodges and boats in Suffixland',
            'sub_title' => 'Sub',
            'introduction' => 'Intro',
            'content' => 'Body',
            'faq_title' => '',
        ]);

        $html = $this->get(route('vacations.country', $slug))->assertOk()->getContent();

        preg_match('/<title>(.*?)<\/title>/s', $html, $match);
        $this->assertStringContainsString(
            'Lodges and boats in Suffixland — '.__('vacations.hub_breadcrumb'),
            html_entity_decode($match[1] ?? '')
        );
    }
}
