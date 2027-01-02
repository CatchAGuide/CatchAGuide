<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseStatus;
use App\Services\Crm\CaseWorkflow;
use App\Services\Crm\Rules\SharedCaseRules;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class CaseWorkflowTest extends CrmTestCase
{
    private CaseWorkflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workflow = app(CaseWorkflow::class);
    }

    public function test_first_opening_sets_owner_and_moves_new_to_clarifying_with_follow_up_tomorrow(): void
    {
        $employee = $this->employee();
        $case = $this->makeCase();

        $this->workflow->open($case, $employee);
        $case->refresh();

        $this->assertSame(CaseStatus::Clarifying, $case->status);
        $this->assertSame($employee->id, $case->owner_id);
        $this->assertNotNull($case->opened_at);
        $this->assertTrue($case->follow_up_date->isSameDay(Carbon::tomorrow()));
        $this->assertSame(1, $case->activities()->where('type', ActivityType::Owner->value)->count());
        $this->assertSame(1, $case->activities()->where('type', ActivityType::Status->value)->count());
    }

    public function test_opening_again_or_by_someone_else_changes_nothing(): void
    {
        $first = $this->employee('First');
        $second = $this->employee('Second');
        $case = $this->makeCase();

        $this->workflow->open($case, $first);
        $this->workflow->open($case->refresh(), $second);

        $this->assertSame($first->id, $case->refresh()->owner_id);
        $this->assertSame(2, $case->activities()->count());
    }

    public function test_opening_keeps_an_existing_owner(): void
    {
        $owner = $this->employee('Owner');
        $case = $this->makeCase(['owner_id' => $owner->id]);

        $this->workflow->open($case, $this->employee('Visitor'));

        $this->assertSame($owner->id, $case->refresh()->owner_id);
    }

    public function test_lost_needs_a_reason(): void
    {
        $case = $this->makeCase(['status' => CaseStatus::Clarifying]);

        $this->expectException(InvalidArgumentException::class);
        $this->workflow->changeStatus($case, CaseStatus::Lost, $this->employee(), '  ');
    }

    public function test_lost_stores_reason_clears_follow_up_and_reopening_clears_reason(): void
    {
        $employee = $this->employee();
        $case = $this->makeCase(['status' => CaseStatus::Clarifying]);

        $this->workflow->changeStatus($case, CaseStatus::Lost, $employee, 'Booked elsewhere');
        $case->refresh();
        $this->assertSame(CaseStatus::Lost, $case->status);
        $this->assertSame('Booked elsewhere', $case->lost_reason);
        $this->assertNull($case->follow_up_date);

        $this->workflow->changeStatus($case, CaseStatus::Clarifying, $employee);
        $case->refresh();
        $this->assertSame(CaseStatus::Clarifying, $case->status);
        $this->assertNull($case->lost_reason);
        $this->assertTrue($case->follow_up_date->isSameDay(Carbon::tomorrow()));

        $statusRows = $case->activities()->where('type', ActivityType::Status->value)->orderBy('id')->get();
        $this->assertSame(['clarifying', 'lost'], [$statusRows[0]->meta['from'], $statusRows[0]->meta['to']]);
        $this->assertSame('Booked elsewhere', $statusRows[0]->body);
    }

    public function test_follow_up_and_owner_changes_are_logged(): void
    {
        $employee = $this->employee();
        $other = $this->employee('Other');
        $case = $this->makeCase();

        $this->workflow->setFollowUp($case, Carbon::today()->addDays(7), $employee);
        $this->workflow->assignOwner($case, $other, $employee);
        $this->workflow->assignOwner($case, $other, $employee); // unchanged: not logged twice

        $case->refresh();
        $this->assertTrue($case->follow_up_date->isSameDay(Carbon::today()->addDays(7)));
        $this->assertSame($other->id, $case->owner_id);
        $owner = $case->activities()->where('type', ActivityType::Owner->value)->sole();
        $this->assertSame($other->name, $owner->meta['to_name']);
        $this->assertSame(1, $case->activities()->where('type', ActivityType::FollowUp->value)->count());
    }

    public function test_task_done_hides_the_task_until_the_case_returns_to_the_step(): void
    {
        $employee = $this->employee();
        $case = $this->makeCase();
        $this->workflow->open($case, $employee);

        $task = $this->workflow->nextTask($case);
        $this->assertSame(SharedCaseRules::TASK_ANSWER_CUSTOMER, $task?->key);

        $this->workflow->completeTask($case, $task->key, $employee);
        $this->assertNull($this->workflow->nextTask($case->refresh()));

        $this->travel(1)->seconds();
        $this->workflow->changeStatus($case, CaseStatus::Lost, $employee, 'No reply');
        $this->travel(1)->seconds();
        $this->workflow->changeStatus($case->refresh(), CaseStatus::Clarifying, $employee);

        $this->assertSame(SharedCaseRules::TASK_ANSWER_CUSTOMER, $this->workflow->nextTask($case->refresh())?->key);
    }

    public function test_completing_a_task_that_is_not_open_is_refused(): void
    {
        $case = $this->makeCase();

        $this->expectException(InvalidArgumentException::class);
        $this->workflow->completeTask($case, SharedCaseRules::TASK_ANSWER_CUSTOMER, $this->employee());
    }

    public function test_only_notes_and_calls_can_be_added(): void
    {
        $case = $this->makeCase();
        $employee = $this->employee();

        $this->workflow->addNote($case, ActivityType::Call, '  Called, will think about it ', $employee);
        $this->assertSame('Called, will think about it', $case->activities()->sole()->body);

        $this->expectException(InvalidArgumentException::class);
        $this->workflow->addNote($case, ActivityType::Status, 'x', $employee);
    }
}
