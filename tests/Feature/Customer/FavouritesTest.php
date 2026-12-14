<?php

namespace Tests\Feature\Customer;

use App\Enums\GuideStatus;
use App\Http\Livewire\Customer\Favourites;
use App\Models\Camp;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\Trip;
use App\Models\User;
use App\Models\WishlistItem;
use App\Presenters\Offers\TourCardPresenter;
use App\Presenters\Vacation\CampCardPresenter;
use App\Presenters\Vacation\TripCardPresenter;
use App\Support\GuideAreaNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Favourites: the heart on listing cards saves tours, camps and trips (AJAX), the Favourites page
 * lists all three, and guides find it in their sidebar.
 */
class FavouritesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost', 'guide_area.enabled' => true, 'guide_area.customer_enabled' => true]);
        URL::forceRootUrl('http://localhost');
    }

    private function customer(): User
    {
        return User::factory()->create(['is_guide' => 0, 'guide_status' => null, 'language' => 'en'])->fresh();
    }

    private function tour(array $extra = []): Guiding
    {
        $guide = User::factory()->create(['is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED]);
        $guiding = new Guiding;
        $guiding->forceFill(array_merge([
            'title' => 'Heart tour '.uniqid(), 'slug' => 'heart-tour-'.uniqid(), 'location' => 'Hamburg', 'status' => 1,
            'max_guests' => 4, 'duration' => 6, 'price' => 400, 'price_type' => 'per_tour',
            'fishing_type_id' => FishingType::query()->value('id'), 'user_id' => $guide->id,
        ], $extra))->save();

        return $guiding;
    }

    private function camp(array $extra = []): Camp
    {
        $camp = new Camp;
        $camp->forceFill(array_merge([
            'title' => 'Heart camp '.uniqid(), 'slug' => 'heart-camp-'.Str::random(8),
            'description_camp' => 'Camp', 'description_area' => 'Area', 'description_fishing' => 'Fishing',
            'location' => 'Småland', 'status' => 'active',
        ], $extra))->save();

        return $camp;
    }

    private function trip(array $extra = []): Trip
    {
        $trip = new Trip;
        $trip->forceFill(array_merge([
            'title' => 'Heart trip '.uniqid(), 'slug' => 'heart-trip-'.Str::random(8), 'location' => 'Hitra', 'status' => 'active',
        ], $extra))->save();

        return $trip;
    }

    public function test_the_heart_saves_and_unsaves_tours_camps_and_trips(): void
    {
        $customer = $this->customer();
        $this->actingAs($customer);

        $listings = ['tour' => $this->tour()->id, 'camp' => $this->camp()->id, 'trip' => $this->trip()->id];
        foreach ($listings as $type => $id) {
            $this->postJson(route('favourites.toggle', ['type' => $type, 'id' => $id]))
                ->assertOk()
                ->assertJson(['saved' => true]);
        }
        $this->assertSame(3, WishlistItem::query()->where('user_id', $customer->id)->count());
        $this->assertDatabaseHas('wishlist_items', ['user_id' => $customer->id, 'camp_id' => $listings['camp'], 'guiding_id' => null]);

        $this->postJson(route('favourites.toggle', ['type' => 'camp', 'id' => $listings['camp']]))
            ->assertOk()
            ->assertJson(['saved' => false, 'count' => 2]);
        $this->assertDatabaseMissing('wishlist_items', ['user_id' => $customer->id, 'camp_id' => $listings['camp']]);
    }

    public function test_guests_get_401_and_paused_or_unknown_listings_cannot_be_saved(): void
    {
        $camp = $this->camp();
        $this->postJson(route('favourites.toggle', ['type' => 'camp', 'id' => $camp->id]))->assertUnauthorized();

        $this->actingAs($this->customer());
        $this->postJson(route('favourites.toggle', ['type' => 'trip', 'id' => $this->trip(['status' => 'draft'])->id]))->assertNotFound();
        $this->postJson(route('favourites.toggle', ['type' => 'tour', 'id' => $this->tour(['status' => 0])->id]))->assertNotFound();
        $this->postJson('/favourites/boat/'.$camp->id)->assertNotFound();
    }

    public function test_hearts_show_the_saved_state_and_render_nothing_for_unknown_types(): void
    {
        $customer = $this->customer();
        $camp = $this->camp();
        $trip = $this->trip();
        WishlistItem::create(['user_id' => $customer->id, 'camp_id' => $camp->id]);
        $this->actingAs($customer);

        $saved = Blade::render('<x-favourite-heart type="camp" :id="$id" />', ['id' => $camp->id]);
        $this->assertStringContainsString('is-saved', $saved);
        $this->assertStringContainsString('aria-pressed="true"', $saved);
        $this->assertStringContainsString(route('favourites.toggle', ['type' => 'camp', 'id' => $camp->id]), $saved);

        $notSaved = Blade::render('<x-favourite-heart type="trip" :id="$id" />', ['id' => $trip->id]);
        $this->assertStringContainsString('aria-pressed="false"', $notSaved);

        $this->assertSame('', trim(Blade::render('<x-favourite-heart type="accommodation" :id="5" />')));
    }

    public function test_listing_cards_carry_the_heart(): void
    {
        $tourCard = app(TourCardPresenter::class)->presentListRow($this->tour());
        $campCard = app(CampCardPresenter::class)->present($this->camp());
        $tripCard = app(TripCardPresenter::class)->present($this->trip());

        $this->assertStringContainsString('data-fav-key="tour:'.$tourCard['id'].'"', Blade::render('<x-offers.list-row :card="$card" />', ['card' => $tourCard]));
        $this->assertStringContainsString('data-fav-key="camp:'.$campCard['id'].'"', Blade::render('<x-vacation.product-card :card="$card" />', ['card' => $campCard]));
        $this->assertStringContainsString('data-fav-key="trip:'.$tripCard['id'].'"', view('components.vacation.partials.slider-card', ['card' => $tripCard])->render());
        $this->assertStringContainsString('data-fav-key="camp:'.$campCard['id'].'"', view('pages.home.partials.offer-card', ['card' => $campCard])->render());
        $this->assertStringContainsString('data-fav-key="camp:'.$campCard['id'].'"', Blade::render('<x-vacation.camp-list-row :card="$card" />', ['card' => $campCard]));
        $this->assertStringContainsString('data-fav-key="trip:'.$tripCard['id'].'"', Blade::render('<x-vacation.trip-list-row :card="$card" />', ['card' => $tripCard]));
    }

    public function test_favourites_page_lists_camps_and_trips_and_removes_them(): void
    {
        $customer = $this->customer();
        $tour = $this->tour();
        $camp = $this->camp();
        $trip = $this->trip();
        $paused = $this->camp(['status' => 'inactive']);
        foreach ([['guiding_id' => $tour->id], ['camp_id' => $camp->id], ['trip_id' => $trip->id], ['camp_id' => $paused->id]] as $row) {
            WishlistItem::create(['user_id' => $customer->id] + $row);
        }

        $this->actingAs($customer);
        Livewire::test(Favourites::class)
            ->assertSee($tour->title)
            ->assertSee($camp->title)
            ->assertSee($trip->title)
            ->assertDontSee($paused->title)
            ->call('remove', $camp->id, 'camp')
            ->assertDontSee($camp->title)
            ->assertSee($trip->title);

        $this->assertDatabaseMissing('wishlist_items', ['user_id' => $customer->id, 'camp_id' => $camp->id]);
        // The old page (people without the customer area) still only shows tours and doesn't break.
        config(['guide_area.customer_enabled' => false]);
        $this->get(route('profile.favoriteguides'))->assertOk()->assertSee($tour->title);
    }

    public function test_guides_have_favourites_in_their_sidebar(): void
    {
        $guide = User::factory()->create(['is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED])->fresh();
        $this->actingAs($guide);

        $keys = collect(GuideAreaNav::sections($guide))->pluck('items')->flatten(1)->pluck('url', 'key');
        $this->assertSame(route('profile.favoriteguides'), $keys['favourites']);
    }
}
