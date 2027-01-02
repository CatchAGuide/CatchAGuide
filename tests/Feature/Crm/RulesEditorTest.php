<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\CaseStatus;
use App\Http\Livewire\Admin\Crm\RulesEditor;
use App\Models\Crm\CrmRuleSet;
use App\Services\Crm\Rules\CaseRulesRegistry;
use App\Services\Crm\Rules\RuleSetDefaults;
use App\Services\Crm\Rules\RuleSetStore;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/**
 * Backoffice › Sales › Rules & logic: versions in crm_rule_sets, not connected to the case flow.
 */
class RulesEditorTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        CrmRuleSet::query()->delete(); // rolled back by DatabaseTransactions
    }

    public function test_defaults_cover_every_flow_and_step_and_mirror_the_coded_rules(): void
    {
        $rules = app(RuleSetStore::class)->current();

        $this->assertSame(array_keys(RuleSetDefaults::FLOWS), array_keys($rules['flows']));
        foreach ($rules['flows'] as $flow) {
            $this->assertSame(array_map(fn (CaseStatus $s) => $s->value, CaseStatus::cases()), array_keys($flow['steps']));
            $this->assertLessThanOrEqual(1, count(array_filter(array_column($flow['steps'], 'start'))));
        }

        $offer = $rules['flows']['camp']['steps']['offer_sent'];
        $this->assertSame(['days', 3], [$offer['follow_up']['unit'], $offer['follow_up']['n']]);
        $this->assertSame(['immediate', 'immediate', 'due', 'due'], array_column($offer['tasks'], 'mark'));
        $this->assertSame(__('crm.task.send_confirmation.keyword'), $offer['tasks'][0]['keyword']);
        $this->assertTrue($rules['flows']['tour_system']['steps']['offer_sent']['start']);
        $this->assertFalse($rules['flows']['tour_system']['steps']['new']['use']);
        $this->assertTrue($rules['flows']['voucher_order']['steps']['booked']['start']);
        $this->assertFalse($rules['flows']['contact']['steps']['completed']['use']);
    }

    public function test_normalize_keeps_only_known_values(): void
    {
        $store = app(RuleSetStore::class);
        $rules = $store->current();
        $rules['flows']['camp']['steps']['new']['follow_up']['unit'] = 'weeks';
        $rules['flows']['camp']['steps']['new']['follow_up']['n'] = 9999;
        $rules['flows']['camp']['steps']['new']['tasks'] = [['mark' => 'bogus', 'condition' => ['x'], 'keyword' => str_repeat('a', 900), 'extra' => 1]];
        $rules['flows']['camp']['steps']['clarifying']['start'] = true; // a second start step
        $rules['evil'] = true;
        unset($rules['flows']['trip']);

        $clean = $store->normalize($rules);

        $new = $clean['flows']['camp']['steps']['new'];
        $this->assertSame('none', $new['follow_up']['unit']);
        $this->assertSame(365, $new['follow_up']['n']);
        $this->assertSame(['mark' => 'due', 'condition' => '', 'keyword' => str_repeat('a', 500), 'text' => ''], $new['tasks'][0]);
        $this->assertTrue($new['start']);
        $this->assertFalse($clean['flows']['camp']['steps']['clarifying']['start']);
        $this->assertArrayNotHasKey('evil', $clean);
        $this->assertSame($store->current()['flows']['trip'], $clean['flows']['trip']);
    }

    public function test_page_is_in_the_sales_menu_and_add_case_is_not(): void
    {
        $this->actingAs($this->employee(), 'employees')->get('/backoffice/sales/rules')
            ->assertOk()
            ->assertSee('class="bo-nav"', false)
            ->assertSee(__('admin.backoffice.menu.sales_rules'))
            ->assertDontSee('>'.__('admin.backoffice.menu.sales_add').'<', false)
            ->assertSee(__('crm.rules.preview'))
            ->assertSeeLivewire(RulesEditor::class);

        config(['crm.enabled' => false]);
        $this->get('/backoffice/sales/rules')->assertNotFound();
        $this->get('/admin/sales/rules')->assertNotFound();
    }

    public function test_saving_stores_a_version_with_a_change_log_and_discard_resets(): void
    {
        $employee = $this->employee();
        $this->actingAs($employee, 'employees');
        $path = 'rules.flows.camp.steps.offer_sent';

        Livewire::test(RulesEditor::class)
            ->set($path.'.follow_up.n', 5)
            ->assertSee(trans_choice('crm.rules.unsaved', 1, ['count' => 1]))
            ->call('discard')
            ->assertSet($path.'.follow_up.n', 3)
            ->call('save')
            ->assertRedirect(route('backoffice.sales.rules'));
        $this->assertSame(0, CrmRuleSet::query()->count(), 'Nothing changed: no version');

        Livewire::test(RulesEditor::class)
            ->set($path.'.follow_up.n', '5')
            ->call('selectFlow', 'trip')
            ->call('toggleUse', 'clarifying')
            ->call('toggleGlobal', 'fallback')
            ->call('save');

        $version = CrmRuleSet::query()->sole();
        $this->assertSame($employee->id, $version->employee_id);
        $this->assertSame(5, $version->rules['flows']['camp']['steps']['offer_sent']['follow_up']['n']);
        $this->assertFalse($version->rules['flows']['trip']['steps']['clarifying']['use']);
        $this->assertTrue($version->rules['globals']['fallback']);
        $this->assertCount(3, $version->changes);
        $this->assertStringContainsString(__('crm.rules.flows.camp.label'), $version->changes[0]);

        // The saved version is what the page shows next, with its log line.
        $this->get('/backoffice/sales/rules')->assertOk()->assertSee($version->changes[0]);
    }

    public function test_task_list_can_be_added_to_reordered_and_trimmed(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $path = 'rules.flows.camp.steps.offer_sent.tasks';
        $first = __('crm.task.send_confirmation.keyword');
        $second = __('crm.task.offer_ended.keyword');

        Livewire::test(RulesEditor::class)
            ->call('moveTask', 'offer_sent', 0, 1)
            ->assertSet($path.'.0.keyword', $second)
            ->assertSet($path.'.1.keyword', $first)
            ->call('moveTask', 'offer_sent', 0, -1) // out of range: nothing
            ->assertSet($path.'.0.keyword', $second)
            ->call('addTask', 'offer_sent')
            ->assertCount($path, 5)
            ->call('removeTask', 'offer_sent', 4)
            ->call('removeTask', 'offer_sent', 0)
            ->assertCount($path, 3)
            ->assertSet($path.'.0.keyword', $first)
            ->call('toggleStart', 'clarifying')
            ->assertSet('rules.flows.camp.steps.clarifying.start', true)
            ->assertSet('rules.flows.camp.steps.new.start', false);
    }

    public function test_saved_rules_do_not_change_the_case_flow_yet(): void
    {
        $store = app(RuleSetStore::class);
        $rules = $store->current();
        $rules['flows']['camp']['steps']['offer_sent']['follow_up']['n'] = 10;
        $rules['flows']['camp']['steps']['clarifying']['tasks'] = [];
        $store->save($rules, null);

        $case = $this->makeCase(['status' => CaseStatus::Clarifying, 'follow_up_date' => Carbon::today()]);
        $coded = app(CaseRulesRegistry::class)->for($case->product_type);

        $this->assertTrue(Carbon::today()->addDays(3)->isSameDay($coded->followUpOnEntry($case, CaseStatus::OfferSent)));
        $this->assertSame('answer_customer', $coded->nextTask($case, [])?->key);
    }
}
