<?php

namespace Tests\Feature\Vacation;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TripMobileLayoutTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
    }

    public function test_trip_contact_button_uses_contact_us_copy_in_both_locales(): void
    {
        $trip = $this->makeTrip();

        $german = $this->get(route('vacations.trips.show', $trip->slug))->assertOk()->getContent();
        $this->assertSame(2, $this->contactButtonCount($german, 'Kontakt aufnehmen'));
        $this->assertSame(0, $this->contactButtonCount($german, 'Kontaktformular'));

        $english = $this->withSession(['locale' => 'en'])
            ->get(route('vacations.trips.show', $trip->slug))
            ->assertOk()
            ->getContent();
        $this->assertSame(2, $this->contactButtonCount($english, 'Contact us'));
        $this->assertSame(0, $this->contactButtonCount($english, 'Contact Form'));
    }

    public function test_live_trip_page_renders_stacked_book_bar_specs_and_search_sheet(): void
    {
        $trip = $this->makeTrip();

        $response = $this->get(route('vacations.trips.show', $trip->slug));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('listing-mobile-book--stacked', $html);
        $this->assertMatchesRegularExpression('/<footer[^>]*class="[^"]*site-footer/', $html);
        $this->assertStringContainsString('trip-offer-page__booking-cta', $html);
        $this->assertSame('Request a quote', __('vacations.request_trip', [], 'en'));
        $this->assertSame('Request a quote', __('vacations.request_trip_bar', [], 'en'));
        $this->assertSame('Unverbindlich anfragen', __('vacations.request_trip', [], 'de'));
        $this->assertSame('Unverbindlich anfragen', __('vacations.request_trip_bar', [], 'de'));
        $this->assertStringContainsString(__('vacations.request_trip_bar'), $html);
        $this->assertStringContainsString(__('vacations.request_trip'), $html);
        $this->assertStringContainsString(__('vacations.per_person'), $html);
        $durationNote = e(__('vacations.product_spec_duration_included', [
            'days' => 7,
            'nights' => 6,
        ]));
        $this->assertStringContainsString('trip-offer-page__booking-note', $html);
        $this->assertSame(2, substr_count($html, $durationNote));
        $this->assertStringNotContainsString('camp-product-specs', $html);
        $this->assertStringContainsString('trip-offer-page__feature-cards', $html);
        $this->assertStringContainsString('trip-offer-page__about-card', $html);
        $this->assertStringContainsString(__('trips.about_this_trip'), $html);
        $this->assertStringContainsString(__('trips.duration'), $html);
        $this->assertStringContainsString(__('trips.group_size'), $html);
        $this->assertStringContainsString(__('trips.people'), $html);
        $this->assertStringContainsString(__('vacations.catalog_header_mobile_trigger_trip'), $html);
        $this->assertStringContainsString(__('vacations.catalog_header_mobile_sheet_title_trip'), $html);
        $this->assertStringContainsString('data-mobile-search-sheet', $html);
        $this->assertStringContainsString('camp-gallery__counter', $html);
        $this->assertStringNotContainsString('trip-offer-page__mobile-sticky-simple', $html);
        $this->assertStringContainsString('vacations-page-header__product-title', $html);
        $this->assertStringContainsString('vacations-page-header__place', $html);
        $this->assertStringContainsString('Bäverfjärden', $html);
        $this->assertStringContainsString(__('vacations.show_on_map'), $html);
    }

    public function test_trip_product_header_falls_back_to_location_when_city_region_country_empty(): void
    {
        $trip = $this->makeTrip([
            'city' => null,
            'region' => null,
            'country' => null,
            'location' => 'Po-Delta bei Adria, Italien',
        ]);

        $response = $this->get(route('vacations.trips.show', $trip->slug));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('vacations-page-header__place', $html);
        $this->assertMatchesRegularExpression(
            '/vacations-page-header__place[\s\S]{0,240}Po-Delta bei Adria, Italien/',
            $html
        );
        $this->assertStringContainsString(__('vacations.show_on_map'), $html);
    }

    public function test_single_occupancy_surcharge_is_hidden_when_null(): void
    {
        $trip = $this->makeTrip(['price_single_room_addition' => null]);

        $response = $this->get(route('vacations.trips.show', $trip->slug));

        $response->assertOk();
        $response->assertDontSee(strtoupper(__('trips.single_supplement')), false);
        $response->assertSee(__('trips.pricing_details_title'), false);
    }

    public function test_single_occupancy_surcharge_is_shown_when_set(): void
    {
        $trip = $this->makeTrip(['price_single_room_addition' => 450]);

        $response = $this->get(route('vacations.trips.show', $trip->slug));

        $response->assertOk();
        $response->assertSee(strtoupper(__('trips.single_supplement')), false);
        $response->assertSee('+€450', false);
    }

    public function test_english_trip_schedule_shows_day_instead_of_tag(): void
    {
        $trip = $this->makeTrip([
            'trip_schedule' => [
                ['time' => 'Tag 1', 'day_label' => 'Anreise', 'description' => 'Transfer'],
                ['time' => 'Tag 2-6', 'day_label' => 'Angeln', 'description' => 'Fünf Tage'],
                ['time' => 'Tag 7', 'day_label' => 'Abreise', 'description' => 'Heimreise'],
            ],
        ]);

        $english = $this->withSession(['locale' => 'en'])
            ->get(route('vacations.trips.show', $trip->slug))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Day 1', $english);
        $this->assertStringContainsString('Day 2-6', $english);
        $this->assertStringContainsString('Day 7', $english);
        $this->assertStringNotContainsString('>Tag 1<', $english);
        $this->assertStringNotContainsString('>Tag 2-6<', $english);

        $german = $this->withSession(['locale' => 'de'])
            ->get(route('vacations.trips.show', $trip->slug))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Tag 1', $german);
        $this->assertStringContainsString('Tag 2-6', $german);
        $this->assertStringContainsString('Tag 7', $german);
        $this->assertStringNotContainsString('>Day 1<', $german);
    }

    public function test_trip_without_duration_omits_the_days_and_nights_note(): void
    {
        $trip = $this->makeTrip([
            'duration_days' => null,
            'duration_nights' => null,
        ]);

        $response = $this->get(route('vacations.trips.show', $trip->slug));

        $response->assertOk();
        $response->assertDontSee('trip-offer-page__booking-note', false);
        // The bar keeps an empty, hidden note element for the checkout script to fill; no visible note.
        $response->assertDontSee('data-camp-booking-price-note>', false);
        $response->assertSee('data-camp-booking-price-note hidden></span>', false);
    }

    public function test_draft_trip_page_does_not_render_the_mobile_book_bar(): void
    {
        $trip = $this->makeTrip(['status' => 'draft']);

        $response = $this->get(route('vacations.trips.show', $trip->slug));

        $response->assertOk();
        $response->assertDontSee('listing-mobile-book--stacked', false);
    }

    public function test_stacked_book_bar_renders_duration_note(): void
    {
        $html = Blade::render(
            '<x-vacation.mobile-book-bar variant="stacked" price-display="€1.290" price-suffix="pro Person" price-note="7 Tage & 6 Nächte inklusive" cta-label="Unverbindlich anfragen" />'
        );

        $this->assertStringContainsString('listing-mobile-book--stacked', $html);
        $this->assertStringContainsString('listing-mobile-book__note', $html);
        $this->assertStringContainsString('7 Tage &amp; 6 Nächte inklusive', $html);
        $this->assertStringContainsString('Unverbindlich anfragen', $html);
    }

    private function contactButtonCount(string $html, string $label): int
    {
        preg_match_all(
            '/class="btn btn-outline-orange"[^>]*>\s*'.preg_quote($label, '/').'\s*<i class="fas fa-arrow-right/',
            $html,
            $matches
        );

        return count($matches[0]);
    }

    private function makeTrip(array $overrides = []): Trip
    {
        $user = User::query()->first() ?? User::factory()->create();

        return Trip::query()->create(array_merge([
            'title' => 'Test Trip Mobile Layout',
            'slug' => 'test-trip-mobile-layout-'.uniqid(),
            'description' => 'Guided pike fishing with full board.',
            'location' => 'Test Location',
            'city' => 'Bäverfjärden',
            'region' => 'Värmland',
            'country' => 'Sweden',
            'status' => 'active',
            'user_id' => $user->id,
            'duration_days' => 7,
            'duration_nights' => 6,
            'group_size_min' => 2,
            'group_size_max' => 6,
            'price_per_person' => 1290,
            'currency' => 'EUR',
            'target_species' => ['Hecht'],
            'catering' => [__('trips.catering_full_board')],
            'gallery_images' => [
                '/images/placeholder.jpg',
                '/images/placeholder_guide.jpg',
            ],
            'thumbnail_path' => '/images/placeholder.jpg',
        ], $overrides));
    }
}
