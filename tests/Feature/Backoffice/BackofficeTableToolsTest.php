<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pagination and phone cards for plain tables come from a script in the backoffice layout only;
 * the old /admin pages stay as they are.
 */
class BackofficeTableToolsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['backoffice.enabled' => true, 'app.url' => 'http://cag.local']);
        URL::forceRootUrl('http://cag.local');
    }

    public function test_table_tools_run_in_the_backoffice_only(): void
    {
        $this->actingAs(Employee::factory()->create(['name' => 'Table tools '.Str::random(6)]), 'employees');

        $this->get('/backoffice/trip-bookings')->assertOk()
            ->assertSee('bo-table-pager', false)
            ->assertSee('bo-stack-table', false)
            ->assertSee(json_encode(__('admin.backoffice.table.next')), false);

        $this->get('/admin/trip-bookings')->assertOk()
            ->assertDontSee('bo-table-pager', false)
            ->assertDontSee('bo-stack-table', false);
    }
}
