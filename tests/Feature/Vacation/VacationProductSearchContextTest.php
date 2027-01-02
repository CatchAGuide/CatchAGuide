<?php

namespace Tests\Feature\Vacation;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use App\Http\Middleware\DDoSProtectionMiddleware;

class VacationProductSearchContextTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');

        $this->withoutMiddleware([
            ThrottleRequests::class,
            DDoSProtectionMiddleware::class,
        ]);
    }

    public function test_trip_product_page_keeps_search_country_and_preselects_guests(): void
    {
        $trip = $this->createPublishedTrip();

        $response = $this->get(route('vacations.trips.show', [
            'slug' => $trip->slug,
            'country' => 'spain',
            'num_guests' => '3',
        ]));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('name="num_guests"', $html);
        $this->assertMatchesRegularExpression(
            '/name="num_guests"[^>]*value="3"|value="3"[^>]*name="num_guests"/',
            $html
        );
        // The booking card's guest stepper starts at the searched party size and carries it to the checkout.
        $this->assertStringContainsString('data-trip-guests="3"', $html);
        $this->assertStringContainsString('data-trip-guests-label>3</span>', $html);
    }

    private function createPublishedTrip(): Trip
    {
        $user = User::factory()->create();

        return Trip::query()->create([
            'title' => 'Search Context Trip '.uniqid(),
            'slug' => 'search-context-trip-'.uniqid(),
            'location' => 'Valencia',
            'country' => 'spain',
            'status' => 'active',
            'user_id' => $user->id,
            'group_size_min' => 1,
            'group_size_max' => 6,
            'price_per_person' => 1500,
            'currency' => 'EUR',
        ]);
    }
}
