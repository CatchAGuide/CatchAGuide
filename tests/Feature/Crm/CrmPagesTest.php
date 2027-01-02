<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Models\Camp;
use App\Models\Crm\CrmCase;
use App\Models\User;
use App\Services\Crm\CaseWorkflow;
use App\Services\Crm\Rules\SharedCaseRules;
use App\Services\Crm\CaseNumberGenerator;

class CrmPagesTest extends CrmTestCase
{
    public function test_pages_are_404_while_the_crm_is_switched_off(): void
    {
        config(['crm.enabled' => false]);
        $this->actingAs($this->employee(), 'employees');

        $this->get(route('backoffice.sales.today'))->assertNotFound();
        $this->get(route('backoffice.sales.cases.index'))->assertNotFound();
        $this->get(route('backoffice.sales.cases.create'))->assertNotFound();
    }

    public function test_pages_need_an_employee_login(): void
    {
        $this->get(route('backoffice.sales.today'))->assertRedirect();
    }

    public function test_today_list_and_add_form_render(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $case = $this->makeCase();

        $this->get(route('backoffice.sales.today'))->assertOk()->assertSee($case->case_number)->assertSee(__('crm.menu.today'));
        $this->get(route('backoffice.sales.today', ['filter' => 'new', 'mine' => 1]))->assertOk();
        $this->get(route('backoffice.sales.cases.index', ['q' => $case->case_number]))->assertOk()->assertSee($case->case_number);
        $this->get(route('backoffice.sales.cases.index', ['status' => 'open', 'owner' => 'none', 'follow_up' => 'today']))->assertOk();
        $this->get(route('backoffice.sales.cases.create'))->assertOk()->assertSee(__('crm.add.submit'));
    }

    public function test_add_case_creates_one_case_per_product_owned_by_the_creator(): void
    {
        $employee = $this->employee();
        $this->actingAs($employee, 'employees');

        $response = $this->post(route('backoffice.sales.cases.store'), [
            'products' => ['camp', 'trip'],
            'channel' => 'phone',
            'customer_name' => 'Anna Angler',
            'customer_phone' => '+49 170 000000',
            'language' => 'de',
            'guests' => 3,
            'country' => 'Norwegen',
            'date_flexible' => '0',
            'call_note' => 'Wants a camp with boat',
        ]);

        $response->assertRedirect(route('backoffice.sales.cases.index'));
        $cases = CrmCase::query()->where('customer_name', 'Anna Angler')->get();
        $this->assertCount(2, $cases);
        $this->assertEqualsCanonicalizing([ProductType::Camp, ProductType::Trip], $cases->pluck('product_type')->all());
        foreach ($cases as $case) {
            $this->assertTrue(CaseNumberGenerator::isValid($case->case_number));
            $this->assertSame(CaseStatus::New, $case->status);
            $this->assertSame(ProcessType::Standard, $case->process_type);
            $this->assertSame($employee->id, $case->owner_id);
            $this->assertSame($employee->id, $case->created_by_id);
            $this->assertSame(['country' => 'Norwegen'], $case->request_details);
            $this->assertTrue($case->follow_up_date->isToday());
            $this->assertSame(1, $case->activities()->where('type', ActivityType::Call->value)->count());
        }
    }

    public function test_add_case_needs_a_product_and_email_or_phone(): void
    {
        $this->actingAs($this->employee(), 'employees');

        $this->post(route('backoffice.sales.cases.store'), ['channel' => 'phone', 'customer_name' => 'X'])
            ->assertSessionHasErrors(['products', 'customer_email', 'customer_phone']);
        $this->post(route('backoffice.sales.cases.store'), ['products' => ['contact'], 'channel' => 'website', 'customer_name' => 'X', 'customer_email' => 'x@example.test'])
            ->assertSessionHasErrors(['products.0', 'channel']);
    }

    public function test_opening_the_case_page_moves_it_to_clarifying(): void
    {
        $employee = $this->employee();
        $this->actingAs($employee, 'employees');
        $case = $this->makeCase();

        $this->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSee($case->case_number)
            ->assertSee(__('crm.task.answer_customer.text'));

        $this->assertSame(CaseStatus::Clarifying, $case->refresh()->status);
        $this->assertSame($employee->id, $case->owner_id);
    }

    public function test_case_actions(): void
    {
        $employee = $this->employee();
        $this->actingAs($employee, 'employees');
        $case = $this->makeCase(['status' => CaseStatus::Clarifying, 'opened_at' => now(), 'owner_id' => $employee->id]);

        $this->post(route('backoffice.sales.cases.status', $case), ['status' => 'lost'])->assertSessionHasErrors('lost_reason');
        $this->post(route('backoffice.sales.cases.status', $case), ['status' => 'lost', 'lost_reason' => 'Not reachable'])
            ->assertRedirect(route('backoffice.sales.cases.show', $case));
        $this->assertSame(CaseStatus::Lost, $case->refresh()->status);

        $this->post(route('backoffice.sales.cases.status', $case), ['status' => 'clarifying'])->assertRedirect();
        $this->post(route('backoffice.sales.cases.follow-up', $case), ['pick' => 'next_week'])->assertRedirect();
        $this->assertTrue($case->refresh()->follow_up_date->isSameDay(today()->addDays(7)));
        $this->post(route('backoffice.sales.cases.follow-up', $case), ['pick' => 'date', 'date' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('date');
        $this->post(route('backoffice.sales.cases.follow-up', $case), ['pick' => 'none'])->assertRedirect();
        $this->assertNull($case->refresh()->follow_up_date);

        $this->post(route('backoffice.sales.cases.owner', $case), ['owner_id' => ''])->assertRedirect();
        $this->assertNull($case->refresh()->owner_id);

        $this->post(route('backoffice.sales.cases.note', $case), ['type' => 'note', 'body' => 'Sent the price list'])->assertRedirect();
        $this->post(route('backoffice.sales.cases.task-done', [$case, 'answer_customer']))->assertRedirect();
        $this->post(route('backoffice.sales.cases.task-done', [$case, 'answer_customer']))->assertSessionHas('crm_error');

        $this->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSee('Sent the price list')
            ->assertSee(__('crm.case.no_open_step'));
    }

    public function test_today_page_uses_the_mockup_work_list_with_counted_chips(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $case = $this->makeCase(['follow_up_date' => now()->subDays(2)]);

        $this->get(route('backoffice.sales.today'))
            ->assertOk()
            ->assertSee('bo-worklist', false)
            ->assertSee('bo-filter-pill__count', false)
            ->assertSee(__('crm.today.list_title'))
            ->assertSee(__('crm.today.mine'))
            ->assertSee($case->case_number);
    }

    public function test_wrap_up_filter_splits_completed_cases_by_the_invoice_task(): void
    {
        $me = $this->employee();
        $this->actingAs($me, 'employees');
        $open = $this->makeCase(['status' => CaseStatus::Completed, 'status_changed_at' => now()->subDays(3)]);
        $sent = $this->makeCase(['status' => CaseStatus::Completed, 'status_changed_at' => now()->subDays(3)]);
        app(CaseWorkflow::class)->log($sent, ActivityType::TaskDone, $me, null, [], SharedCaseRules::TASK_CREATE_INVOICE);
        $booked = $this->makeCase(['status' => CaseStatus::Booked]);

        $this->get(route('backoffice.sales.cases.index', ['status' => 'open']))->assertOk()->assertDontSee('name="wrap_up"', false);

        $this->get(route('backoffice.sales.cases.index', ['status' => 'completed']))
            ->assertOk()->assertSee('name="wrap_up"', false)->assertSee($open->case_number)->assertSee($sent->case_number);

        $this->get(route('backoffice.sales.cases.index', ['status' => 'completed', 'wrap_up' => 'invoice_open']))
            ->assertOk()->assertSee($open->case_number)->assertDontSee($sent->case_number)->assertDontSee($booked->case_number);

        $this->get(route('backoffice.sales.cases.index', ['status' => 'completed', 'wrap_up' => 'invoice_sent']))
            ->assertOk()->assertSee($sent->case_number)->assertDontSee($open->case_number);
    }

    public function test_list_shows_the_listing_title_and_counts_per_filter_option(): void
    {
        $me = $this->employee();
        $this->actingAs($me, 'employees');
        $camp = Camp::withoutEvents(fn () => Camp::query()->create([
            'title' => 'Lakeside Pike Camp '.uniqid(),
            'slug' => 'lakeside-pike-camp-'.uniqid(),
            'description_camp' => 'Camp',
            'description_area' => 'Area',
            'description_fishing' => 'Fishing',
            'location' => 'Sweden',
            'status' => 'active',
            'user_id' => User::factory()->create()->id,
        ]));
        $name = 'Counted Customer '.uniqid();
        $this->makeCase(['customer_name' => $name.' A', 'listing_type' => ProductType::Camp->value, 'listing_id' => $camp->id, 'request_details' => ['request' => 'Cabin with boat']]);
        $this->makeCase(['customer_name' => $name.' B', 'owner_id' => $me->id, 'travel_from' => now()->addMonth()]);
        $this->makeCase(['customer_name' => $name.' C', 'product_type' => ProductType::Trip, 'status' => CaseStatus::Lost]);

        $response = $this->get(route('backoffice.sales.cases.index', ['q' => $name]))->assertOk();

        // The listing title replaces the request text, which stays as the hover text.
        $response->assertSee($camp->title)->assertSee('title="Cabin with boat"', false);
        // Open cases only (the status filter counts too): 2 camps, no trip.
        $response->assertSee(ProductType::Camp->label().' (2)')->assertSee(ProductType::Trip->label().' (0)');
        $response->assertSee(__('crm.list.owner_me').' (1)')->assertSee(__('crm.list.owner_none').' (1)');
        $response->assertSee(__('crm.list.travel_filter.none').' (1)');

        // A select's own filter doesn't narrow its counts, the others do.
        $this->get(route('backoffice.sales.cases.index', ['q' => $name, 'product' => ProductType::Trip->value, 'status' => 'all']))
            ->assertOk()->assertSee(ProductType::Camp->label().' (2)')->assertSee(ProductType::Trip->label().' (1)')
            ->assertSee(__('crm.list.owner_none').' (1)');
    }

    public function test_offers_list_has_no_new_offer_button_while_the_crm_is_on(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $create = route('admin.sales.offers.create');

        $this->get(route('admin.sales.offers.index'))->assertOk()->assertDontSee('href="'.$create.'"', false);

        config(['crm.enabled' => false]);
        $this->get(route('admin.sales.offers.index'))->assertOk()->assertSee('href="'.$create.'"', false);
    }

    public function test_search_finds_cases_by_listing_title_and_request_text(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $word = 'Zanderbucht'.uniqid();
        $camp = Camp::withoutEvents(fn () => Camp::query()->create([
            'title' => 'Camp '.$word,
            'slug' => 'camp-'.strtolower($word),
            'description_camp' => 'Camp',
            'description_area' => 'Area',
            'description_fishing' => 'Fishing',
            'location' => 'Sweden',
            'status' => 'active',
            'user_id' => User::factory()->create()->id,
        ]));
        $byListing = $this->makeCase(['listing_type' => ProductType::Camp->value, 'listing_id' => $camp->id]);
        $byRequest = $this->makeCase(['request_details' => ['request' => 'Wants the Ärger-free '.$word.' package']]);
        $other = $this->makeCase();

        $this->get(route('backoffice.sales.cases.index', ['q' => strtolower($word), 'status' => 'all']))
            ->assertOk()->assertSee($byListing->case_number)->assertSee($byRequest->case_number)->assertDontSee($other->case_number);
        $this->get(route('backoffice.sales.cases.index', ['q' => 'ärger-free '.$word, 'status' => 'all']))
            ->assertOk()->assertSee($byRequest->case_number)->assertDontSee($byListing->case_number);
    }
}
