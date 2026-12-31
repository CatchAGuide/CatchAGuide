<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Models\Crm\CrmCase;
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
}
