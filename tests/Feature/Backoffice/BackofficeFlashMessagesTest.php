<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Many old admin pages print neither validation errors nor a 'message' flash. The backoffice layout
 * lists what the page doesn't show itself, so a form (also inside the modal) never fails silently,
 * and it doesn't repeat what the page already prints. Controller flashes go through admin.flash.*.
 */
class BackofficeFlashMessagesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
        $this->actingAs(Employee::factory()->create(), 'employees');
    }

    private function withErrors(array $messages): static
    {
        return $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag($messages))]);
    }

    public function test_validation_errors_a_page_does_not_print_are_listed_by_the_layout(): void
    {
        $customer = User::factory()->create();

        $this->withErrors(['firstname' => ['The first name field is required.']])
            ->get('/backoffice/customers/'.$customer->id.'/edit?bo_modal=1')
            ->assertOk()
            ->assertSee('bo-flash--errors', false)
            ->assertSee(__('admin.backoffice.form_not_saved'))
            ->assertSee('The first name field is required.');
    }

    public function test_errors_the_page_prints_itself_are_not_repeated(): void
    {
        $response = $this->withErrors(['title' => ['Unique error text for this test.']])
            ->get('/backoffice/monthly-highlights/create')
            ->assertOk()
            ->assertDontSee('bo-flash--errors', false);

        $this->assertSame(1, substr_count($response->getContent(), 'Unique error text for this test.'));
    }

    public function test_a_message_flash_is_shown_once(): void
    {
        $this->withSession(['message' => 'Flashed as message.'])
            ->get('/backoffice/customers')
            ->assertOk()
            ->assertSee('bo-flash--success', false)
            ->assertSee('Flashed as message.');
    }

    public function test_crm_and_sales_flashes_are_shown_by_the_layout(): void
    {
        config(['crm.enabled' => true]);

        $this->withSession(['crm_notice' => 'Crm notice for this test.', 'sales_error' => 'Sales error for this test.'])
            ->get('/backoffice/sales/cases')
            ->assertOk()
            ->assertSee('<div class="bo-flash bo-flash--success" role="status">Crm notice for this test.</div>', false)
            ->assertSee('<div class="bo-flash bo-flash--error" role="alert">Sales error for this test.</div>', false);
    }

    public function test_a_sales_notice_the_page_prints_itself_is_not_repeated(): void
    {
        $response = $this->withSession(['sales_notice' => 'Sales notice for this test.'])
            ->get('/backoffice/sales/offers')
            ->assertOk();

        $this->assertSame(1, substr_count($response->getContent(), 'Sales notice for this test.'));
    }

    public function test_a_customer_update_flashes_in_the_admins_language(): void
    {
        $customer = User::factory()->create();
        app()->setLocale('en');

        $this->from('/backoffice/customers/'.$customer->id.'/edit')
            ->put('/backoffice/customers/'.$customer->id, ['firstname' => 'Updated'])
            ->assertSessionHas('success', 'Customer updated.');
    }
}
