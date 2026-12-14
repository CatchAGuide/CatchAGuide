<?php

namespace Tests\Unit\Presenters\Offers;

use App\Models\Guiding;
use App\Presenters\Offers\TourCardPresenter;
use App\Services\Translation\ListingViewTranslationService;
use Mockery;
use Tests\TestCase;

class TourCardPresenterGuestPriceTest extends TestCase
{
    public function test_list_row_defaults_to_one_guest_total_pricing(): void
    {
        $guiding = $this->guiding([
            'price_type' => 'per_person',
            'prices' => json_encode([
                ['person' => 1, 'amount' => 150],
                ['person' => 2, 'amount' => 369],
            ]),
        ]);

        $card = app(TourCardPresenter::class)->presentListRow($guiding);

        $this->assertNull($card['listing_price_prefix']);
        $this->assertSame('150€', $card['listing_price_display']);
        $this->assertNull($card['listing_price_suffix']);
        $this->assertSame(
            __('offers.price_per_person_for_guests', ['price' => '150€', 'count' => 1]),
            $card['listing_price_note']
        );
    }

    public function test_list_row_shows_guest_total_and_subtle_per_person_note(): void
    {
        $guiding = $this->guiding([
            'price_type' => 'per_person',
            'prices' => json_encode([
                ['person' => 1, 'amount' => 150],
                ['person' => 2, 'amount' => 369],
            ]),
        ]);

        $card = app(TourCardPresenter::class)->presentListRow($guiding, 2);

        $this->assertNull($card['listing_price_prefix']);
        $this->assertSame('369€', $card['listing_price_display']);
        $this->assertNull($card['listing_price_suffix']);
        $this->assertSame(
            __('offers.price_per_person_for_guests', ['price' => '185€', 'count' => 2]),
            $card['listing_price_note']
        );
    }

    /**
     * Search/guest-count context must never land on this crawlable card link (see CLAUDE.md's
     * "SEO / catalog page conventions") — it's restored on the detail page from session
     * (ListingSearchStateService) instead. The $query argument is accepted for call-site
     * compatibility but must not affect the URL.
     */
    public function test_list_row_url_never_carries_search_query(): void
    {
        $guiding = $this->guiding([
            'price_type' => 'per_person',
            'prices' => json_encode([
                ['person' => 1, 'amount' => 150],
                ['person' => 3, 'amount' => 369],
            ]),
        ]);

        $card = app(TourCardPresenter::class)->presentListRow($guiding, 3, [
            'place' => 'Düsseldorf, Deutschland',
            'placeLat' => 51.2277,
            'placeLng' => 6.7735,
            'city' => 'Düsseldorf',
            'country' => 'germany',
            'num_guests' => 3,
        ]);

        $this->assertSame(route('guidings.show', ['slug' => 'test-tour']), $card['url']);
        $this->assertNull(parse_url($card['url'], PHP_URL_QUERY));
    }

    public function test_present_without_query_keeps_a_bare_product_url(): void
    {
        $guiding = $this->guiding([]);

        $card = app(TourCardPresenter::class)->present($guiding);

        $this->assertSame(
            route('guidings.show', ['slug' => 'test-tour']),
            $card['url']
        );
    }

    public function test_list_row_location_prefers_city_and_country_over_raw_location(): void
    {
        $guiding = $this->guiding([
            'city' => 'Ludwigshafen',
            'country' => 'Germany',
            'location' => 'Some stale street address',
        ]);

        $card = app(TourCardPresenter::class)->presentListRow($guiding);

        $this->assertSame('Ludwigshafen, Germany', $card['location']);
    }

    public function test_checkout_summary_uses_stored_locale_title(): void
    {
        $guiding = $this->guiding([
            'title' => 'Raubfischangeln auf dem Veluwemeer',
            'language' => 'de',
            'city' => 'Veluwemeer',
        ]);

        $translations = Mockery::mock(ListingViewTranslationService::class);
        $translations->shouldReceive('applyToGuiding')
            ->once()
            ->with($guiding)
            ->andReturnUsing(function (Guiding $model): void {
                $model->translated = ['title' => 'Predator fishing on Lake Veluwe'];
            });

        $summary = (new TourCardPresenter($translations))->presentCheckoutSummary($guiding);

        $this->assertSame('Predator fishing on Lake Veluwe', $summary['title']);
        $this->assertSame('Veluwemeer', $summary['location']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function guiding(array $attributes): Guiding
    {
        $guiding = new Guiding(array_merge([
            'id' => 99,
            'title' => 'Test tour',
            'slug' => 'test-tour',
            'location' => 'Berlin',
            'max_guests' => 4,
        ], $attributes));
        $guiding->id = 99;

        return $guiding;
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
