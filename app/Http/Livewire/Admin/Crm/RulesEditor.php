<?php

namespace App\Http\Livewire\Admin\Crm;

use App\Enums\Crm\CaseStatus;
use App\Services\Crm\Rules\RuleSetDefaults;
use App\Services\Crm\Rules\RuleSetStore;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Backoffice › Sales › Rules & logic, laid out like the mockup (EnRules): a tab per product flow,
 * a row per process step that opens to its entry, follow-up and tasks, global switches and the
 * change log. Saving stores a new version (RuleSetStore); the CRM workflow doesn't read it yet.
 */
class RulesEditor extends Component
{
    /** @var array<string, mixed> */
    public array $rules = [];

    /** @var array<string, mixed> */
    public array $saved = [];

    public string $flow = 'camp';

    public string $open = 'offer_sent';

    /** @var array<string, bool> step keys ("camp.offer_sent") in edit mode */
    public array $editing = [];

    public function mount(RuleSetStore $store): void
    {
        $this->rules = $store->current();
        $this->saved = $this->rules;
    }

    public function selectFlow(string $flow): void
    {
        if (array_key_exists($flow, RuleSetDefaults::FLOWS)) {
            $this->flow = $flow;
            $this->open = '';
        }
    }

    public function toggleStep(string $status): void
    {
        $this->open = $this->open === $status ? '' : $status;
    }

    public function toggleEdit(string $status): void
    {
        $key = $this->flow.'.'.$status;
        $this->editing[$key] = ! ($this->editing[$key] ?? false);
    }

    public function toggleUse(string $status): void
    {
        if ($this->validStatus($status)) {
            $this->rules['flows'][$this->flow]['steps'][$status]['use'] = ! $this->step($status)['use'];
        }
    }

    public function toggleStart(string $status): void
    {
        if (! $this->validStatus($status)) {
            return;
        }
        $on = ! $this->step($status)['start'];
        foreach (CaseStatus::cases() as $case) {
            $this->rules['flows'][$this->flow]['steps'][$case->value]['start'] = $on && $case->value === $status;
        }
    }

    public function toggleFollowUp(string $status): void
    {
        if ($this->validStatus($status)) {
            $this->rules['flows'][$this->flow]['steps'][$status]['follow_up']['on'] = ! $this->step($status)['follow_up']['on'];
        }
    }

    public function addTask(string $status): void
    {
        if ($this->validStatus($status)) {
            $this->rules['flows'][$this->flow]['steps'][$status]['tasks'][] = [
                'mark' => 'due', 'condition' => __('crm.rules.new_condition'), 'keyword' => '', 'text' => '',
            ];
        }
    }

    public function removeTask(string $status, int $index): void
    {
        if ($this->validStatus($status)) {
            $tasks = $this->step($status)['tasks'];
            unset($tasks[$index]);
            $this->rules['flows'][$this->flow]['steps'][$status]['tasks'] = array_values($tasks);
        }
    }

    public function moveTask(string $status, int $index, int $by): void
    {
        if (! $this->validStatus($status)) {
            return;
        }
        $tasks = $this->step($status)['tasks'];
        $target = $index + $by;
        if (! isset($tasks[$index], $tasks[$target])) {
            return;
        }
        [$tasks[$index], $tasks[$target]] = [$tasks[$target], $tasks[$index]];
        $this->rules['flows'][$this->flow]['steps'][$status]['tasks'] = $tasks;
    }

    public function toggleGlobal(string $key): void
    {
        if (in_array($key, RuleSetDefaults::GLOBALS, true)) {
            $this->rules['globals'][$key] = ! ($this->rules['globals'][$key] ?? false);
        }
    }

    public function discard(): void
    {
        $this->rules = $this->saved;
        $this->editing = [];
    }

    public function save(RuleSetStore $store): void
    {
        $version = $store->save($this->rules, Auth::guard('employees')->user());
        $this->rules = $store->current();
        $this->saved = $this->rules;
        $this->editing = [];
        session()->flash('crm_notice', $version === null
            ? __('crm.rules.nothing_to_save')
            : __('crm.rules.saved', ['version' => $store->versionCount()]));
        $this->redirectRoute('backoffice.sales.rules');
    }

    public function render(RuleSetStore $store): View
    {
        $pending = $store->changes($store->normalize($this->saved), $store->normalize($this->rules));

        return view('livewire.admin.crm.rules-editor', [
            'flows' => RuleSetDefaults::FLOWS,
            'statuses' => CaseStatus::cases(),
            'pending' => $pending,
            'dirtyFlows' => $this->dirtyFlows(),
            'history' => $store->history(),
            'marks' => RuleSetDefaults::MARKS,
            'units' => RuleSetDefaults::UNITS,
            'references' => RuleSetDefaults::REFERENCES,
            'globals' => RuleSetDefaults::GLOBALS,
        ]);
    }

    /**
     * @return array<string, bool>
     */
    private function dirtyFlows(): array
    {
        $dirty = [];
        foreach (array_keys(RuleSetDefaults::FLOWS) as $flow) {
            $dirty[$flow] = ($this->rules['flows'][$flow] ?? null) != ($this->saved['flows'][$flow] ?? null);
        }

        return $dirty;
    }

    /**
     * @return array<string, mixed>
     */
    private function step(string $status): array
    {
        return $this->rules['flows'][$this->flow]['steps'][$status];
    }

    private function validStatus(string $status): bool
    {
        return CaseStatus::tryFrom($status) !== null && isset($this->rules['flows'][$this->flow]['steps'][$status]);
    }
}
