<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Models\Crm\CrmCase;
use App\Enums\Crm\CaseChannel;
use App\Services\Crm\CaseListQuery;
use App\Services\Crm\CaseNeighbours;
use App\Services\Crm\SalesOverview;
use Illuminate\Support\Carbon;

/**
 * The backoffice dashboard and the case page in the CRM mockup's layout.
 */
class CasePageLayoutTest extends CrmTestCase
{
    public function test_case_page_shows_the_mockup_header_process_bar_and_keeps_every_form(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $case = $this->makeCase(['product_type' => ProductType::Camp]);

        $response = $this->get(route('backoffice.sales.cases.show', $case))->assertOk();

        $response->assertSee('bo-case__header', false)
            ->assertSee('bo-process__steps', false)
            ->assertSee('aria-current="step"', false)
            ->assertSee(__('crm.case.back_overview'))
            ->assertSee(__('crm.case.next_step'))
            ->assertSee($case->customer_name);

        foreach (['status', 'owner', 'follow-up', 'note', 'email', 'details', 'offers.store'] as $action) {
            $response->assertSee(route('backoffice.sales.cases.'.$action, $case), false);
        }

        // Opening moved it to Clarifying (D10), so the second step is the current one.
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/is-done[^>]*>\s*<span class="bo-process__bar"><\/span>\s*<span class="bo-process__name">'.preg_quote(CaseStatus::New->label(ProductType::Camp), '/').'/', $html);
    }

    public function test_lost_case_shows_the_lost_banner_with_its_reason(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $case = $this->makeCase(['status' => CaseStatus::Lost, 'lost_reason' => 'Found another camp']);

        $this->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSee(__('crm.case.lost_banner', ['reason' => 'Found another camp']));
    }

    public function test_neighbours_follow_the_all_requests_order_among_open_cases(): void
    {
        CrmCase::query()->update(['status' => CaseStatus::Closed->value]);
        $older = $this->makeCase(['created_at' => Carbon::now()->subDays(3)]);
        $middle = $this->makeCase(['created_at' => Carbon::now()->subDays(2)]);
        $newer = $this->makeCase(['created_at' => Carbon::now()->subDay()]);
        $this->makeCase(['status' => CaseStatus::Lost, 'created_at' => Carbon::now()->subDays(2)]);

        $result = app(CaseNeighbours::class)->for($middle);

        $this->assertSame(2, $result['position']);
        $this->assertSame(3, $result['total']);
        $this->assertSame($newer->id, $result['previous']->id);
        $this->assertSame($older->id, $result['next']->id);
    }

    public function test_sales_overview_counts_open_cases_by_status_and_follow_up(): void
    {
        $me = $this->employee();
        CrmCase::query()->update(['status' => CaseStatus::Closed->value]);
        $this->makeCase(['follow_up_date' => Carbon::yesterday()]);
        $this->makeCase(['status' => CaseStatus::Booked, 'follow_up_date' => Carbon::today()]);
        $this->makeCase(['status' => CaseStatus::Lost, 'follow_up_date' => Carbon::yesterday()]);

        $overview = app(SalesOverview::class)->for($me);

        $this->assertSame(1, $overview['byStatus']['new']);
        $this->assertSame(1, $overview['byStatus']['booked']);
        $this->assertSame(0, $overview['byStatus']['clarifying']);
        $this->assertSame(1, $overview['overdue']);
        $this->assertSame(1, $overview['dueToday']);
        $this->assertSame(2, $overview['todayTotal']);
        $this->assertLessThanOrEqual(SalesOverview::TODAY_PREVIEW, count($overview['today']));
    }

    public function test_backoffice_dashboard_has_sales_tiles_and_the_old_dashboard_does_not(): void
    {
        $this->actingAs($this->employee(), 'employees');
        CrmCase::query()->update(['status' => CaseStatus::Closed->value]);
        $case = $this->makeCase();

        $this->get(route('backoffice.index'))
            ->assertOk()
            ->assertSee('bo-kpis', false)
            ->assertSee(__('admin.backoffice.dashboard.todo'))
            ->assertSee($case->case_number)
            ->assertSee(route('backoffice.sales.today'), false);

        // route() follows the shell of the last request, so the old admin is reached by path.
        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('bo-kpis', false)
            ->assertSee('revenueChart', false);
    }

    public function test_backoffice_dashboard_without_the_crm_has_no_sales_block(): void
    {
        config(['crm.enabled' => false]);
        $this->actingAs($this->employee(), 'employees');

        $this->get(route('backoffice.index'))
            ->assertOk()
            ->assertSee(__('admin.backoffice.dashboard.business'))
            ->assertDontSee(__('admin.backoffice.dashboard.todo'));
    }

    public function test_requests_list_shows_open_cases_by_default_with_status_counts(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $open = $this->makeCase();
        $lost = $this->makeCase(['status' => CaseStatus::Lost, 'lost_reason' => 'No reply']);

        $this->get(route('backoffice.sales.cases.index', ['q' => $open->case_number]))
            ->assertOk()->assertSee('bo-caselist', false)->assertSee($open->case_number);
        $this->get(route('backoffice.sales.cases.index', ['q' => $lost->case_number]))
            ->assertOk()->assertDontSee($lost->case_number.'</span>', false);
        $this->get(route('backoffice.sales.cases.index', ['q' => $lost->case_number, 'status' => 'lost']))
            ->assertOk()->assertSee($lost->case_number)->assertSee('No reply');
        $this->get(route('backoffice.sales.cases.index', ['status' => 'all', 'sort' => 'follow_up', 'dir' => 'desc']))
            ->assertOk()->assertSee('aria-sort="descending"', false);
    }

    public function test_list_query_filters_by_source_and_counts_per_status(): void
    {
        $me = $this->employee();
        $query = app(CaseListQuery::class);
        $phone = $this->makeCase(['channel' => CaseChannel::Phone, 'customer_name' => 'Source Filter Person']);
        $this->makeCase(['channel' => CaseChannel::Email, 'customer_name' => 'Source Filter Person']);

        $found = $query->paginate(['q' => 'Source Filter Person', 'channel' => 'phone', 'status' => 'open'], $me);
        $counts = $query->statusCounts(['q' => 'Source Filter Person'], $me);

        $this->assertSame([$phone->id], $found->pluck('id')->all());
        $this->assertSame(2, $counts['new']);
        $this->assertSame(2, $counts['open']);
        $this->assertSame(0, $counts['lost']);
    }
}
