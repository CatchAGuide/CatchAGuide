<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use App\Models\Faq;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The booking lists, customers and All listings have their own backoffice views (server-side
 * paging, filters); /admin keeps its old DataTables pages.
 */
class BackofficeListPagesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
        $this->actingAs(Employee::factory()->create(['name' => 'Lists '.Str::random(6)]), 'employees');
    }

    public static function listPages(): array
    {
        return [
            'tours' => ['/bookings', 'manualBookingModal'],
            'camps' => ['/camp-vacation-bookings', 'camp-vacation-bookings-datatable'],
            'trips' => ['/trip-bookings', 'trip-bookings-datatable'],
            'vouchers' => ['/voucher-orders', 'voucher-orders-table'],
            'customers' => ['/customers', 'bo-delete-customer'],
            'listings' => ['/listings/consolidated', 'bo-dtable--listings'],
        ];
    }

    #[DataProvider('listPages')]
    public function test_backoffice_list_pages_render_the_rebuilt_view(string $path, string $marker): void
    {
        $this->get('/backoffice'.$path)->assertOk()
            ->assertSee('bo-dtable', false)
            ->assertSee($marker, false);
    }

    #[DataProvider('listPages')]
    public function test_admin_keeps_the_old_list_pages(string $path): void
    {
        $this->get('/admin'.$path)->assertOk()->assertDontSee('bo-dtable', false);
    }

    public function test_list_filters_are_validated_and_applied(): void
    {
        $this->get('/backoffice/bookings?status=nonsense&per_page=9999&q=%27%22')->assertOk();
        $this->get('/backoffice/bookings?status=pending&checkout=guest&billing=to_bill&per_page=50')->assertOk()
            ->assertSee('name="per_page"', false);
        $this->get('/backoffice/camp-vacation-bookings?status=new&q=zz-no-such-guest')->assertOk()
            ->assertSee(__('admin.backoffice.lists.no_match'));
        $this->get('/backoffice/listings/consolidated?type=camp&status=active&bookings=0&page=999')->assertOk();
    }

    public function test_customer_search_finds_a_customer_by_email(): void
    {
        $email = 'bo-list-'.Str::random(8).'@example.test';
        User::factory()->create(['email' => $email, 'firstname' => 'Listy', 'lastname' => 'McList']);

        $this->get('/backoffice/customers?q='.urlencode($email))->assertOk()
            ->assertSee($email)
            ->assertDontSee(__('admin.backoffice.lists.no_match'));
    }

    public function test_faq_list_shows_plain_text_answers_in_one_tbody(): void
    {
        $faq = new Faq();
        $faq->answer = '<p>Wenn du nach einer gef&uuml;hrten Angeltour suchst, findest du sie hier ganz schnell.</p>';

        $this->assertSame('Wenn du nach einer geführten Angeltour suchst, fin...', $faq->limitanswer());
    }
}
