<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\TodayPriority;
use App\Services\Crm\TodayQuery;
use Illuminate\Support\Carbon;

class TodayQueryTest extends CrmTestCase
{
    public function test_sorts_overdue_then_new_then_due_today_and_leaves_out_the_rest(): void
    {
        $me = $this->employee();
        $dueToday = $this->makeCase(['status' => CaseStatus::Clarifying, 'opened_at' => Carbon::now(), 'follow_up_date' => Carbon::today()]);
        $new = $this->makeCase(['status' => CaseStatus::New, 'follow_up_date' => Carbon::today()]);
        $overdue = $this->makeCase(['status' => CaseStatus::Clarifying, 'opened_at' => Carbon::now(), 'follow_up_date' => Carbon::today()->subDays(2)]);
        $later = $this->makeCase(['status' => CaseStatus::Clarifying, 'opened_at' => Carbon::now(), 'follow_up_date' => Carbon::today()->addDay()]);
        $noFollowUp = $this->makeCase(['status' => CaseStatus::Booked, 'opened_at' => Carbon::now(), 'follow_up_date' => null]);
        $closed = $this->makeCase(['status' => CaseStatus::Closed, 'opened_at' => Carbon::now(), 'follow_up_date' => Carbon::today()->subDay()]);

        $rows = app(TodayQuery::class)->get($me)['rows'];
        $ours = $rows->filter(fn ($row) => in_array($row['case']->id, [$dueToday->id, $new->id, $overdue->id, $later->id, $noFollowUp->id, $closed->id], true))->values();

        $this->assertSame([$overdue->id, $new->id, $dueToday->id], $ours->map(fn ($row) => $row['case']->id)->all());
        $this->assertSame([TodayPriority::Overdue, TodayPriority::New, TodayPriority::DueToday], $ours->pluck('priority')->all());
        $this->assertSame('answer_customer', $ours[0]['task']?->key);
    }

    public function test_filter_and_mine(): void
    {
        $me = $this->employee('Me');
        $other = $this->employee('Other');
        $mineOverdue = $this->makeCase(['status' => CaseStatus::Clarifying, 'opened_at' => Carbon::now(), 'owner_id' => $me->id, 'follow_up_date' => Carbon::today()->subDay()]);
        $unassignedNew = $this->makeCase(['status' => CaseStatus::New, 'follow_up_date' => Carbon::today()]);
        $othersOverdue = $this->makeCase(['status' => CaseStatus::Clarifying, 'opened_at' => Carbon::now(), 'owner_id' => $other->id, 'follow_up_date' => Carbon::today()->subDay()]);

        $query = app(TodayQuery::class);
        $ids = fn (array $result) => $result['rows']->pluck('case.id')->all();

        $overdue = $ids($query->get($me, 'overdue'));
        $this->assertContains($mineOverdue->id, $overdue);
        $this->assertContains($othersOverdue->id, $overdue);
        $this->assertNotContains($unassignedNew->id, $overdue);

        $mine = $ids($query->get($me, 'all', true));
        $this->assertContains($mineOverdue->id, $mine);
        $this->assertContains($unassignedNew->id, $mine);
        $this->assertNotContains($othersOverdue->id, $mine);
    }
}
