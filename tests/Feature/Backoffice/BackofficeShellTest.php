<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use App\Support\Backoffice\BackofficeMenu;
use App\Support\Backoffice\AdminShell;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The two admin shells: the old /admin keeps its layout, the new /backoffice shows the same
 * pages in the mockup's shell and holds the Sales CRM.
 */
class BackofficeShellTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['backoffice.enabled' => true, 'crm.enabled' => false, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
    }

    private function employee(): Employee
    {
        return Employee::factory()->create(['name' => 'Backoffice tester '.Str::random(6)]);
    }

    public function test_backoffice_is_off_unless_enabled(): void
    {
        config(['backoffice.enabled' => false]);

        $this->actingAs($this->employee(), 'employees')->get('/backoffice')->assertNotFound();
    }

    public function test_guests_go_to_the_admin_login(): void
    {
        $this->get('/backoffice')->assertRedirect(route('admin.auth.logins'));
    }

    public function test_backoffice_shows_shared_pages_in_its_own_shell(): void
    {
        $response = $this->actingAs($this->employee(), 'employees')->get('/backoffice/customers');

        $response->assertOk()
            ->assertSee('class="bo-nav"', false)
            ->assertSee(__('admin.backoffice.menu.group_operations'))
            ->assertSee(__('admin.backoffice.menu.category_pages'))
            ->assertSee(__('admin.backoffice.switch_to_old'))
            ->assertDontSee('class="app-sidebar"', false);

        // Links inside the shared page stay in the backoffice.
        $response->assertSee('http://cag.local/backoffice/customers/', false)
            ->assertDontSee('http://cag.local/admin/customers/', false);
    }

    public function test_old_admin_keeps_its_layout_and_has_no_crm(): void
    {
        config(['crm.enabled' => true]);

        $this->actingAs($this->employee(), 'employees')->get('/admin/customers')
            ->assertOk()
            ->assertSee('class="app-sidebar"', false)
            ->assertDontSee('class="bo-nav"', false)
            ->assertDontSee(__('crm.menu.today'))
            ->assertSee('http://cag.local/admin/customers/', false)
            ->assertSee(__('admin.backoffice.switch_to_new'));

        $this->get('/admin/sales/crm/today')->assertNotFound();
    }

    public function test_crm_menu_and_pages_exist_only_in_the_backoffice_with_the_crm_on(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee, 'employees')->get('/backoffice')
            ->assertOk()
            ->assertDontSee(__('admin.backoffice.menu.sales_today'));
        $this->get('/backoffice/sales/today')->assertNotFound();

        config(['crm.enabled' => true]);

        $this->get('/backoffice')->assertOk()->assertSee(__('admin.backoffice.menu.sales_today'));
        $this->get('/backoffice/sales/today')->assertOk()->assertSee('class="bo-nav"', false);
    }

    public function test_route_names_follow_the_shell_of_the_request(): void
    {
        $this->app->instance('request', Request::create('http://cag.local/backoffice/bookings'));

        $this->assertTrue(AdminShell::isBackoffice());
        $this->assertSame('http://cag.local/backoffice/customers', route('admin.customers.index'));
        $this->assertSame('http://cag.local/backoffice/customers', redirect()->route('admin.customers.index')->getTargetUrl());
        // Names without a backoffice twin keep theirs.
        $this->assertSame('http://cag.local/admin/logins', route('admin.auth.logins'));
        $this->assertSame('http://cag.local/admin', AdminShell::legacyRoute('admin.index'));
        $this->assertSame('/backoffice', AdminShell::basePath());

        $this->app->instance('request', Request::create('http://cag.local/admin/bookings'));

        $this->assertFalse(AdminShell::isBackoffice());
        $this->assertSame('http://cag.local/admin/customers', route('admin.customers.index'));
        $this->assertSame('/admin', AdminShell::basePath());
    }

    public function test_every_menu_entry_links_into_the_backoffice(): void
    {
        config(['crm.enabled' => true]);
        $this->actingAs($this->employee(), 'employees');
        $this->app->instance('request', Request::create('http://cag.local/backoffice'));

        $urls = [];
        foreach (app(BackofficeMenu::class)->groups(auth('employees')->user()) as $group) {
            foreach ($group['items'] as $item) {
                foreach ($item['children'] ?: [$item] as $entry) {
                    $urls[] = $entry['url'];
                }
            }
        }

        $this->assertGreaterThan(50, count($urls));
        foreach ($urls as $url) {
            $this->assertStringStartsWith('http://cag.local/backoffice', $url);
        }
    }

    public function test_every_menu_entry_and_group_has_a_visible_label(): void
    {
        config(['crm.enabled' => true]);
        $this->actingAs($this->employee(), 'employees');
        $this->app->instance('request', Request::create('http://cag.local/backoffice'));

        $blank = [];
        foreach (app(BackofficeMenu::class)->groups(auth('employees')->user()) as $group) {
            foreach ($group['items'] as $item) {
                foreach (array_merge([$item], $item['children']) as $entry) {
                    if (! filled($entry['label']) || str_starts_with($entry['label'], 'admin.')) {
                        $blank[] = $entry['url'] ?? '(group)';
                    }
                }
            }
        }

        $this->assertSame([], $blank);
    }
}
