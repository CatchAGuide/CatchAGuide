@use('App\Enums\Crm\ProductType')
@php
    $product = ProductType::from($flows[$flow]);
    $followUpText = function (array $fu): string {
        if (! $fu['on']) { return __('crm.rules.fu.off'); }
        if ($fu['unit'] === 'immediately') { return __('crm.rules.fu.immediately'); }
        if ($fu['unit'] === 'none') { return __('crm.rules.fu.none'); }
        $sign = in_array($fu['reference'], ['before_arrival', 'before_valid_until'], true) ? '−' : '+';
        $ref = $fu['reference'] === 'none' ? '' : ' '.__('crm.rules.reference.'.$fu['reference']);

        return $sign.trans_choice('crm.rules.fu.days', (int) $fu['n'], ['count' => (int) $fu['n']]).$ref;
    };
@endphp
<div class="bo-rules">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('crm.rules.heading') }}</h1>
            <p class="bo-page__sub bo-rules__intro">{{ __('crm.rules.subheading') }}</p>
        </div>
        <div class="bo-inline">
            @if($pending !== [])
                <span class="bo-rules__dirty">{{ trans_choice('crm.rules.unsaved', count($pending), ['count' => count($pending)]) }}</span>
                <button type="button" class="bo-btn bo-btn--ghost" wire:click="discard">{{ __('crm.rules.discard') }}</button>
            @endif
            <button type="button" class="bo-btn bo-btn--primary" wire:click="save" @disabled($pending === []) wire:loading.attr="disabled">{{ __('crm.rules.save') }}</button>
        </div>
    </div>

    <div class="bo-banner bo-banner--info bo-rules__preview" role="note">{{ __('crm.rules.preview') }}</div>

    <section class="bo-card bo-card--flush" aria-labelledby="bo-rules-steps">
        <div class="bo-rules__head">
            <h2 id="bo-rules-steps" class="bo-card__title">{{ __('crm.rules.steps_title') }}</h2>
            <div class="bo-rules__tabs" role="tablist" aria-label="{{ __('crm.rules.product') }}">
                @foreach($flows as $key => $flowProduct)
                    <button type="button" role="tab" aria-selected="{{ $flow === $key ? 'true' : 'false' }}"
                            @class(['bo-filter-pill', 'is-on' => $flow === $key]) wire:click="selectFlow('{{ $key }}')">
                        {{ __('crm.rules.flows.'.$key.'.label') }}
                        @if($dirtyFlows[$key] ?? false)<span class="bo-rules__dot" title="{{ __('crm.rules.unsaved_flow') }}"></span>@endif
                    </button>
                @endforeach
            </div>
            <p class="bo-hint">{{ __('crm.rules.flows.'.$flow.'.hint') }}</p>
        </div>

        <ol class="bo-rules__steps">
            @foreach($statuses as $status)
                @php
                    $s = $status->value;
                    $step = $rules['flows'][$flow]['steps'][$s];
                    $isOpen = $open === $s;
                    $editing = (bool) ($this->editing[$flow.'.'.$s] ?? false);
                    $taskCount = count($step['tasks']);
                    $path = 'rules.flows.'.$flow.'.steps.'.$s;
                @endphp
                <li @class(['bo-rules__step', 'is-open' => $isOpen, 'is-skipped' => ! $step['use']]) wire:key="step-{{ $flow }}-{{ $s }}">
                    <button type="button" class="bo-rules__row" wire:click="toggleStep('{{ $s }}')" aria-expanded="{{ $isOpen ? 'true' : 'false' }}">
                        <span class="bo-rules__arrow" aria-hidden="true">{{ $isOpen ? '▾' : '▸' }}</span>
                        <span class="bo-rules__name">
                            <span class="bo-chip bo-chip--{{ $s }}">{{ $status->label($product) }}</span>
                            @if($step['use'] && $step['start'])<span class="bo-rules__start">{{ __('crm.rules.start') }}</span>@endif
                        </span>
                        <span class="bo-rules__entry">{{ $step['use'] ? ($step['entry'] ?: '–') : __('crm.rules.skipped') }}</span>
                        @if($step['use'])
                            <span class="bo-rules__fu">{{ $followUpText($step['follow_up']) }}</span>
                            <span class="bo-rules__count">{{ $taskCount ? trans_choice('crm.rules.task_count', $taskCount, ['count' => $taskCount]) : __('crm.rules.no_task') }}</span>
                        @endif
                    </button>

                    @if($isOpen)
                        <div class="bo-rules__panel">
                            <div class="bo-rules__panel-head">
                                <span class="bo-muted">{{ __('crm.rules.flows.'.$flow.'.label') }} · {{ $status->label($product) }}</span>
                                <div class="bo-inline">
                                    <button type="button" class="bo-btn bo-btn--ghost bo-btn--sm" wire:click="toggleUse('{{ $s }}')">{{ $step['use'] ? __('crm.rules.skip_step') : __('crm.rules.use_step') }}</button>
                                    @if($step['use'])
                                        <button type="button" @class(['bo-btn', 'bo-btn--sm', 'bo-btn--primary' => $editing, 'bo-btn--ghost' => ! $editing]) wire:click="toggleEdit('{{ $s }}')">{{ $editing ? __('crm.rules.done') : __('crm.rules.edit') }}</button>
                                    @endif
                                </div>
                            </div>

                            @if(! $step['use'])
                                <p class="bo-rules__skip">{{ __('crm.rules.skipped_text', ['product' => __('crm.rules.flows.'.$flow.'.label')]) }}</p>
                            @else
                                <div class="bo-rules__grid">
                                    <div class="bo-rules__box">
                                        <div class="bo-rules__box-title">{{ __('crm.rules.entry_title') }}</div>
                                        @if($editing)
                                            <label class="visually-hidden" for="rules-entry-{{ $s }}">{{ __('crm.rules.entry_title') }}</label>
                                            <textarea id="rules-entry-{{ $s }}" rows="3" class="form-control" wire:model.blur="{{ $path }}.entry"></textarea>
                                            <label class="bo-rules__check">
                                                <input type="checkbox" @checked($step['start']) wire:click="toggleStart('{{ $s }}')">
                                                {{ __('crm.rules.start_step') }}
                                            </label>
                                        @else
                                            <p class="bo-rules__text">{{ $step['entry'] ?: '–' }}</p>
                                            @if($step['start'])<p class="bo-rules__text bo-rules__text--start">✓ {{ __('crm.rules.start_step') }}</p>@endif
                                        @endif
                                    </div>

                                    <div class="bo-rules__box">
                                        <div class="bo-rules__box-title bo-rules__box-title--row">
                                            <span>{{ __('crm.rules.follow_up_title') }}</span>
                                            <button type="button" role="switch" aria-checked="{{ $step['follow_up']['on'] ? 'true' : 'false' }}" aria-label="{{ __('crm.rules.follow_up_active') }}"
                                                    @class(['bo-switch', 'is-on' => $step['follow_up']['on']]) wire:click="toggleFollowUp('{{ $s }}')"><span></span></button>
                                        </div>
                                        @if($editing)
                                            <div class="bo-rules__fu-edit">
                                                <label class="visually-hidden" for="rules-n-{{ $s }}">{{ __('crm.rules.interval') }}</label>
                                                <input id="rules-n-{{ $s }}" type="number" min="0" max="365" class="form-control bo-rules__n" wire:model.blur="{{ $path }}.follow_up.n">
                                                <label class="visually-hidden" for="rules-unit-{{ $s }}">{{ __('crm.rules.unit') }}</label>
                                                <select id="rules-unit-{{ $s }}" class="form-select" wire:model.live="{{ $path }}.follow_up.unit">
                                                    @foreach($units as $unit)<option value="{{ $unit }}">{{ __('crm.rules.unit_option.'.$unit) }}</option>@endforeach
                                                </select>
                                                <label class="visually-hidden" for="rules-ref-{{ $s }}">{{ __('crm.rules.reference_label') }}</label>
                                                <select id="rules-ref-{{ $s }}" class="form-select" wire:model.live="{{ $path }}.follow_up.reference">
                                                    @foreach($references as $reference)<option value="{{ $reference }}">{{ __('crm.rules.reference.'.$reference) }}</option>@endforeach
                                                </select>
                                            </div>
                                            <label class="visually-hidden" for="rules-hint-{{ $s }}">{{ __('crm.rules.note') }}</label>
                                            <input id="rules-hint-{{ $s }}" type="text" class="form-control" placeholder="{{ __('crm.rules.note') }}" wire:model.blur="{{ $path }}.follow_up.hint">
                                        @else
                                            <p @class(['bo-rules__fu-big', 'is-off' => ! $step['follow_up']['on'] || $step['follow_up']['unit'] === 'none'])>{{ $followUpText($step['follow_up']) }}</p>
                                            @if($step['follow_up']['hint'])<p class="bo-hint">{{ $step['follow_up']['hint'] }}</p>@endif
                                        @endif
                                    </div>
                                </div>

                                <div class="bo-rules__tasks">
                                    <div class="bo-rules__tasks-head">
                                        <span class="bo-rules__box-title">{{ __('crm.rules.tasks_title') }}</span>
                                        <span class="bo-hint">{{ __('crm.rules.tasks_hint') }}</span>
                                    </div>
                                    @forelse($step['tasks'] as $i => $task)
                                        <div class="bo-rules__task" wire:key="task-{{ $flow }}-{{ $s }}-{{ $i }}">
                                            <div class="bo-rules__task-head">
                                                <span class="bo-rules__prio">{{ $i + 1 }}</span>
                                                @if($editing)
                                                    <label class="visually-hidden" for="rules-mark-{{ $s }}-{{ $i }}">{{ __('crm.rules.marker') }}</label>
                                                    <select id="rules-mark-{{ $s }}-{{ $i }}" class="form-select bo-rules__mark-select" wire:model.live="{{ $path }}.tasks.{{ $i }}.mark">
                                                        @foreach($marks as $mark)<option value="{{ $mark }}">{{ __('crm.rules.mark.'.$mark) }}</option>@endforeach
                                                    </select>
                                                    <label class="visually-hidden" for="rules-cond-{{ $s }}-{{ $i }}">{{ __('crm.rules.condition') }}</label>
                                                    <input id="rules-cond-{{ $s }}-{{ $i }}" type="text" class="form-control bo-rules__grow" placeholder="{{ __('crm.rules.condition') }}" wire:model.blur="{{ $path }}.tasks.{{ $i }}.condition">
                                                    <span class="bo-rules__tools">
                                                        <button type="button" class="bo-icon-btn" wire:click="moveTask('{{ $s }}', {{ $i }}, -1)" aria-label="{{ __('crm.rules.raise') }}" @disabled($i === 0)>↑</button>
                                                        <button type="button" class="bo-icon-btn" wire:click="moveTask('{{ $s }}', {{ $i }}, 1)" aria-label="{{ __('crm.rules.lower') }}" @disabled($i === $taskCount - 1)>↓</button>
                                                        <button type="button" class="bo-icon-btn bo-icon-btn--danger" wire:click="removeTask('{{ $s }}', {{ $i }})" aria-label="{{ __('crm.rules.delete') }}">✕</button>
                                                    </span>
                                                @else
                                                    <span class="bo-rules__mark bo-rules__mark--{{ $task['mark'] }}">{{ __('crm.rules.mark.'.$task['mark']) }}</span>
                                                    <span class="bo-strong">{{ __('crm.rules.if', ['condition' => $task['condition']]) }}</span>
                                                @endif
                                            </div>
                                            <div class="bo-rules__task-body">
                                                <div>
                                                    <span class="bo-rules__label">{{ __('crm.rules.keyword') }}</span>
                                                    @if($editing)
                                                        <input type="text" class="form-control" aria-label="{{ __('crm.rules.keyword') }}" wire:model.blur="{{ $path }}.tasks.{{ $i }}.keyword">
                                                    @else
                                                        <span class="bo-rules__keyword">{{ $task['keyword'] ?: '–' }}</span>
                                                    @endif
                                                </div>
                                                <div>
                                                    <span class="bo-rules__label">{{ __('crm.rules.task_text') }}</span>
                                                    @if($editing)
                                                        <input type="text" class="form-control" aria-label="{{ __('crm.rules.task_text') }}" wire:model.blur="{{ $path }}.tasks.{{ $i }}.text">
                                                    @else
                                                        <span>{{ $task['text'] ?: '–' }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @empty
                                        <p class="bo-hint">{{ __('crm.rules.no_tasks') }}</p>
                                    @endforelse
                                    @if($editing)
                                        <div><button type="button" class="bo-btn bo-btn--ghost bo-btn--sm" wire:click="addTask('{{ $s }}')">+ {{ __('crm.rules.add_task') }}</button></div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    <section class="bo-card bo-section" aria-labelledby="bo-rules-globals">
        <h2 id="bo-rules-globals" class="bo-section__title">{{ __('crm.rules.global_title') }}</h2>
        @foreach($globals as $key)
            <button type="button" class="bo-rules__global" role="switch" aria-checked="{{ ($rules['globals'][$key] ?? false) ? 'true' : 'false' }}" wire:click="toggleGlobal('{{ $key }}')">
                <span @class(['bo-switch', 'is-on' => $rules['globals'][$key] ?? false])><span></span></span>
                {{ __('crm.rules.globals.'.$key) }}
            </button>
        @endforeach
    </section>

    <section class="bo-card bo-section" aria-labelledby="bo-rules-log">
        <h2 id="bo-rules-log" class="bo-section__title">{{ __('crm.rules.log_title') }}</h2>
        @forelse($history as $version)
            @foreach(($version->changes ?: [__('crm.rules.log.saved')]) as $line)
                <div class="bo-rules__log">
                    <span class="bo-muted">{{ $version->created_at?->format('d.m.Y, H:i') }}</span>
                    <span class="bo-strong">{{ $version->employee?->name ?? '–' }}</span>
                    <span>{{ $line }}</span>
                </div>
            @endforeach
        @empty
            <p class="bo-hint">{{ __('crm.rules.log_empty') }}</p>
        @endforelse
    </section>
</div>
