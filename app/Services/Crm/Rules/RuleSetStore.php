<?php

namespace App\Services\Crm\Rules;

use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProductType;
use App\Models\Crm\CrmRuleSet;
use App\Models\Employee;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Versions of the Rules & logic page. The newest saved version is "current"; before the first save
 * the defaults (RuleSetDefaults) are. Only this page reads it: the CRM workflow keeps using the
 * rule classes until the editor is connected (decided 1 Jan 2027: build the page first).
 */
class RuleSetStore
{
    private const TEXT_MAX = 500;

    private const MAX_TASKS = 12;

    public function __construct(private RuleSetDefaults $defaults)
    {
    }

    public function latest(): ?CrmRuleSet
    {
        return CrmRuleSet::query()->latest('id')->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function current(): array
    {
        $saved = $this->latest()?->rules;

        return $this->normalize(is_array($saved) ? $saved : $this->defaults->build());
    }

    /**
     * @return Collection<int, CrmRuleSet>
     */
    public function history(int $limit = 20): Collection
    {
        return CrmRuleSet::query()->with('employee:id,name')->latest('id')->limit($limit)->get();
    }

    public function versionCount(): int
    {
        return CrmRuleSet::query()->count();
    }

    /**
     * Saves $rules as a new version when something changed. Returns the new version, or null.
     *
     * @param  array<string, mixed>  $rules
     */
    public function save(array $rules, ?Employee $employee): ?CrmRuleSet
    {
        $before = $this->current();
        $after = $this->normalize($rules);
        $changes = $this->changes($before, $after);
        if ($changes === []) {
            return null;
        }

        return CrmRuleSet::query()->create([
            'rules' => $after,
            'changes' => $changes,
            'employee_id' => $employee?->id,
        ]);
    }

    /**
     * Short lines for the change log: "Camp · Offer sent: follow-up, tasks".
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    public function changes(array $before, array $after): array
    {
        $lines = [];
        foreach (RuleSetDefaults::FLOWS as $flow => $product) {
            foreach (CaseStatus::cases() as $status) {
                $old = $before['flows'][$flow]['steps'][$status->value];
                $new = $after['flows'][$flow]['steps'][$status->value];
                if ($old === $new) {
                    continue;
                }
                $parts = [];
                if ($old['use'] !== $new['use']) {
                    $parts[] = __($new['use'] ? 'crm.rules.log.used' : 'crm.rules.log.skipped');
                }
                if ($old['entry'] !== $new['entry'] || $old['start'] !== $new['start']) {
                    $parts[] = __('crm.rules.log.entry');
                }
                if ($old['follow_up'] !== $new['follow_up']) {
                    $parts[] = __('crm.rules.log.follow_up');
                }
                if ($old['tasks'] !== $new['tasks']) {
                    $parts[] = __('crm.rules.log.tasks');
                }
                $lines[] = __('crm.rules.flows.'.$flow.'.label').' · '.$status->label(ProductType::from($product)).': '.implode(', ', $parts);
            }
        }
        foreach (RuleSetDefaults::GLOBALS as $key) {
            if ($before['globals'][$key] !== $after['globals'][$key]) {
                $lines[] = __('crm.rules.globals.'.$key).': '.__($after['globals'][$key] ? 'crm.rules.log.on' : 'crm.rules.log.off');
            }
        }

        return $lines;
    }

    /**
     * Only known keys, right types, bounded texts; a missing flow or step comes from the defaults.
     * Exactly one start step per flow at most.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    public function normalize(array $rules): array
    {
        $defaults = null;
        $flows = [];
        foreach (array_keys(RuleSetDefaults::FLOWS) as $flow) {
            $steps = [];
            $startSeen = false;
            foreach (CaseStatus::cases() as $status) {
                $step = $rules['flows'][$flow]['steps'][$status->value] ?? null;
                if (! is_array($step)) {
                    $defaults ??= $this->defaults->build();
                    $step = $defaults['flows'][$flow]['steps'][$status->value];
                }
                $clean = $this->step($step);
                if ($clean['start']) {
                    $clean['start'] = ! $startSeen && $clean['use'];
                    $startSeen = $startSeen || $clean['start'];
                }
                $steps[$status->value] = $clean;
            }
            $flows[$flow] = ['steps' => $steps];
        }

        $globals = [];
        foreach (RuleSetDefaults::GLOBALS as $key) {
            $globals[$key] = (bool) ($rules['globals'][$key] ?? false);
        }

        return ['flows' => $flows, 'globals' => $globals];
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function step(array $step): array
    {
        $followUp = is_array($step['follow_up'] ?? null) ? $step['follow_up'] : [];
        $tasks = array_values(array_filter(is_array($step['tasks'] ?? null) ? $step['tasks'] : [], 'is_array'));

        return [
            'use' => (bool) ($step['use'] ?? false),
            'start' => (bool) ($step['start'] ?? false),
            'entry' => $this->text($step['entry'] ?? ''),
            'follow_up' => [
                'on' => (bool) ($followUp['on'] ?? true),
                'n' => max(0, min(365, (int) ($followUp['n'] ?? 0))),
                'unit' => $this->oneOf($followUp['unit'] ?? null, RuleSetDefaults::UNITS, 'none'),
                'reference' => $this->oneOf($followUp['reference'] ?? null, RuleSetDefaults::REFERENCES, 'none'),
                'hint' => $this->text($followUp['hint'] ?? ''),
            ],
            'tasks' => array_map(fn (array $task) => [
                'mark' => $this->oneOf($task['mark'] ?? null, RuleSetDefaults::MARKS, 'due'),
                'condition' => $this->text($task['condition'] ?? ''),
                'keyword' => $this->text($task['keyword'] ?? ''),
                'text' => $this->text($task['text'] ?? ''),
            ], array_slice($tasks, 0, self::MAX_TASKS)),
        ];
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? Str::limit(trim((string) $value), self::TEXT_MAX, '') : '';
    }

    /**
     * @param  list<string>  $allowed
     */
    private function oneOf(mixed $value, array $allowed, string $fallback): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $fallback;
    }
}
