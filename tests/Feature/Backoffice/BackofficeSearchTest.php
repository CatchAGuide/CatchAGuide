<?php

namespace Tests\Feature\Backoffice;

use App\Enums\VoucherDesign;
use App\Models\Booking;
use App\Models\Camp;
use App\Models\CategoryEntity;
use App\Models\CampVacationBooking;
use App\Models\Employee;
use App\Models\Guiding;
use App\Models\Method;
use App\Models\Target;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Services\Support\SupportTicketService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Backoffice searches (audit 2 Jan 2027): full names, listing titles, a missing last name, the phone,
 * and umlauts in any case.
 */
class BackofficeSearchTest extends TestCase
{
    use DatabaseTransactions;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
        $this->actingAs(Employee::factory()->create(['name' => 'Search '.Str::random(6)]), 'employees');
        $this->tag = 'Srch'.Str::lower(Str::random(8));
    }

    public function test_tour_bookings_match_the_guest_and_guide_full_name(): void
    {
        $guest = User::factory()->create(['firstname' => 'Mira', 'lastname' => $this->tag.'guest']);
        $guide = User::factory()->create(['firstname' => 'Lars', 'lastname' => $this->tag.'guide']);
        $guiding = $this->guiding(['user_id' => $guide->id]);
        $booking = Booking::withoutEvents(fn () => Booking::create([
            'guiding_id' => $guiding->id,
            'user_id' => $guest->id,
            'email' => $this->tag.'@example.test',
            'count_of_users' => 2,
            'book_date' => now()->addWeek()->toDateString(),
            'status' => 'pending',
            'token' => Str::random(32),
        ]));

        foreach (['Mira '.$this->tag.'guest', 'Lars '.$this->tag.'guide'] as $term) {
            $this->get('/backoffice/bookings?q='.urlencode($term))->assertOk()->assertSee($booking->email);
        }
        $this->get('/backoffice/bookings?q='.urlencode('Lars '.$this->tag.'nobody'))->assertOk()->assertDontSee($booking->email);
    }

    public function test_camp_requests_match_the_camp_title(): void
    {
        $camp = Camp::withoutEvents(fn () => Camp::query()->create([
            'title' => 'Camp '.$this->tag,
            'slug' => 'camp-'.$this->tag,
            'description_camp' => 'Camp',
            'description_area' => 'Area',
            'description_fishing' => 'Fishing',
            'location' => 'Sweden',
            'status' => 'active',
            'user_id' => User::factory()->create()->id,
        ]));
        $request = CampVacationBooking::query()->create([
            'source_type' => CampVacationBooking::SOURCE_CAMP,
            'source_id' => $camp->id,
            'preferred_date' => now()->addMonth()->toDateString(),
            'number_of_persons' => 2,
            'first_name' => 'Tilda',
            'last_name' => 'Angler',
            'name' => 'Tilda Angler',
            'email' => $this->tag.'@example.test',
            'phone' => '1700000000',
            'status' => CampVacationBooking::STATUS_NEW,
        ]);

        $this->get('/backoffice/camp-vacation-bookings?q='.urlencode('camp '.$this->tag))->assertOk()->assertSee($request->email);
    }

    public function test_voucher_orders_match_a_name_without_last_name_and_the_phone(): void
    {
        $order = VoucherOrder::create([
            'voucher_code' => 'CAG-V-'.strtoupper(Str::random(6)),
            'guiding_id' => 0,
            'guide_id' => User::factory()->create()->id,
            'tour_title_snapshot' => 'Search Tour',
            'number_of_guests' => 2,
            'price_total' => 100,
            'currency' => 'EUR',
            'recipient_names' => 'Max',
            'buyer_first_name' => 'Jochen '.$this->tag,
            'buyer_last_name' => null,
            'buyer_email' => $this->tag.'@example.test',
            'buyer_phone_country_code' => '+49',
            'buyer_phone' => '151 '.substr(preg_replace('/\D/', '', (string) microtime(true)), -7),
            'design_type' => VoucherDesign::GuideOwn,
            'language' => 'de',
            'voucher_language' => 'de',
            'valid_until' => now()->addYear(),
            'commission_rate' => 0.1,
        ]);

        $this->get('/backoffice/voucher-orders?q='.urlencode('Jochen '.$this->tag))->assertOk()->assertSee($order->buyer_email);
        $this->get('/backoffice/voucher-orders?q='.urlencode($order->buyer_phone))->assertOk()->assertSee($order->buyer_email);
        $this->get('/backoffice/voucher-orders?q='.urlencode('50%_'))->assertOk();
    }

    public function test_support_tickets_match_the_first_and_full_name(): void
    {
        $user = User::factory()->create(['firstname' => $this->tag.'first', 'lastname' => 'Kunde']);
        $ticket = app(SupportTicketService::class)->open($user, 'payment', 'Invoice question', 'Please check my invoice.', []);

        foreach ([$this->tag.'first', $this->tag.'first Kunde'] as $term) {
            $this->get('/backoffice/support-tickets?status=all&q='.urlencode($term))->assertOk()->assertSee($ticket->number);
        }
    }

    public function test_all_listings_match_umlauts_in_any_case(): void
    {
        $guiding = $this->guiding(['title' => 'Äschen in Österreich '.$this->tag]);

        foreach (['österreich '.$this->tag, 'ÄSCHEN IN', 'Österreich '.$this->tag] as $term) {
            $this->get('/backoffice/listings/consolidated?type=guiding&q='.urlencode($term))->assertOk()->assertSee(e($guiding->title), false);
        }
    }

    /** The DataTables build the admin loads (1.10) has no `new DataTable()`: that call threw and left the table without search. */
    public function test_admin_views_set_up_data_tables_through_jquery(): void
    {
        $offenders = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), 'new DataTable(')) {
                $offenders[] = str_replace(resource_path('views'), '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders);
        $this->get('/backoffice/page-attribute/en')->assertOk()->assertSee("$('#attributeTable').DataTable()", false);
    }

    public function test_category_lists_search_by_name_slug_and_parent(): void
    {
        $country = CategoryEntity::withoutEvents(fn () => CategoryEntity::query()->create(['type' => 'country', 'name' => 'Land '.$this->tag, 'slug' => 'land-'.$this->tag, 'countrycode' => 'ZZ']));
        $region = CategoryEntity::withoutEvents(fn () => CategoryEntity::query()->create(['type' => 'region', 'name' => 'Gegend '.$this->tag, 'slug' => 'gegend-'.$this->tag, 'country_id' => $country->id]));
        $city = CategoryEntity::withoutEvents(fn () => CategoryEntity::query()->create(['type' => 'city', 'name' => 'Stadt', 'slug' => 'stadt-'.$this->tag, 'country_id' => $country->id, 'region_id' => $region->id]));
        $method = Method::withoutEvents(fn () => Method::query()->create(['name' => 'Methode '.$this->tag, 'name_en' => 'Method EN '.$this->tag]));
        $target = Target::withoutEvents(fn () => Target::query()->create(['name' => 'Fisch '.$this->tag, 'name_en' => 'Fish EN '.$this->tag]));

        foreach (['backoffice', 'admin'] as $shell) {
            $this->get("/{$shell}/category/country?q=".urlencode('land '.$this->tag))->assertOk()->assertSee($country->slug);
            $this->get("/{$shell}/category/region?q=".urlencode('Land '.$this->tag))->assertOk()->assertSee($region->name);
            $this->get("/{$shell}/category/city?q=".urlencode('stadt-'.$this->tag))->assertOk()->assertSee('/category/city/'.$city->id.'/edit');
            $this->get("/{$shell}/category/methods?q=".urlencode('method en '.$this->tag))->assertOk()->assertSee($method->name);
            $this->get("/{$shell}/category/target-fish?q=".urlencode('Fish EN '.$this->tag))->assertOk()->assertSee($target->name);
        }

        $this->get('/backoffice/category/city?q='.urlencode('zzqx'.$this->tag))->assertOk()
            ->assertDontSee('/category/city/'.$city->id.'/edit')
            ->assertSee(__('admin.category_pages.search.empty', ['term' => 'zzqx'.$this->tag]))
            ->assertSee('name="q"', false);
    }

    private function guiding(array $attributes): Guiding
    {
        return Guiding::withoutEvents(fn () => Guiding::create($attributes + [
            'title' => 'Search Tour '.$this->tag,
            'location' => 'Test Bay',
            'slug' => 'search-tour-'.$this->tag,
            'max_guests' => 4,
            'duration' => 3,
            'fishing_type_id' => 1,
            'user_id' => User::factory()->create()->id,
        ]));
    }
}
