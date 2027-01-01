<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Add and edit forms open in a modal on desktop: every backoffice page carries the dialog, and the
 * same page opened with ?bo_modal=1 (inside the modal's frame) renders without the sidebar and header.
 * On mobile the script leaves links alone, so the form opens as a full page.
 */
class BackofficeFormModalTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
        $this->actingAs(Employee::factory()->create(), 'employees');
    }

    public function test_a_normal_page_has_the_form_modal_and_the_shell(): void
    {
        $this->get('/backoffice/customers')
            ->assertOk()
            ->assertSee('id="bo-form-modal"', false)
            ->assertSee('id="bo-nav"', false)
            ->assertSee(__('admin.backoffice.modal_full_page'))
            ->assertDontSee('class="bo bo-framed"', false);
    }

    public function test_a_form_opened_in_the_modal_has_no_sidebar_header_or_nested_modal(): void
    {
        $this->get('/backoffice/employees/create?bo_modal=1')
            ->assertOk()
            ->assertSee('class="bo bo-framed"', false)
            ->assertDontSee('id="bo-form-modal"', false)
            ->assertDontSee('id="bo-nav"', false)
            ->assertSee('BoFormModal', false);
    }

    public function test_the_closed_modal_is_hidden_in_the_compiled_css(): void
    {
        // A theme rule (dialog { display: block }) once left the closed modal under every page.
        $this->assertStringContainsString('.bo-modal:not([open]){display:none}', file_get_contents(public_path('css/backoffice.css')));
    }
}
