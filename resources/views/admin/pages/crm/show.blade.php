@extends('admin.layouts.app')
@use('App\Enums\Crm\CaseStatus')

{{-- Backoffice › Sales › case page, laid out like the CRM mockup's case pages (EnTour, EnCamp, …):
     header with the process bar, Next step, product panel, customer, emails, activity. --}}

@section('title', __('crm.case.title', ['number' => $case->case_number]))

@php
    $flow = array_values(array_filter($statuses, fn (CaseStatus $status) => $status->isOpen()));
    $current = array_search($case->status, $flow, true);
    $stepIndex = $case->status === CaseStatus::Closed ? count($flow) : ($current === false ? -1 : $current);
    $followUp = $case->follow_up_date;
    $nextTag = match (true) {
        (bool) $task?->immediate => 'immediate',
        $case->status === CaseStatus::New => 'new',
        $followUp !== null && $followUp->isBefore(today()) => 'overdue',
        $followUp !== null && $followUp->isToday() => 'today',
        default => null,
    };
    $tagStyle = ['immediate' => 'danger', 'overdue' => 'warning', 'new' => 'primary', 'today' => 'info'];
    $editErrors = $errors->hasAny(['status', 'lost_reason', 'owner_id']);
@endphp

@section('content')
<div class="bo-page bo-case">
    <div class="bo-case__nav">
        <a href="{{ route('backoffice.sales.cases.index') }}" class="bo-btn bo-btn--ghost">‹ {{ __('crm.case.back_overview') }}</a>
        @if($neighbours['total'] > 1)
            <div class="bo-inline">
                <span class="bo-muted">{{ __('crm.case.position', ['position' => $neighbours['position'], 'total' => $neighbours['total']]) }}</span>
                @if($neighbours['previous'])
                    <a href="{{ route('backoffice.sales.cases.show', $neighbours['previous']) }}" class="bo-btn bo-btn--ghost" rel="prev">‹ {{ __('crm.case.previous') }}</a>
                @endif
                @if($neighbours['next'])
                    <a href="{{ route('backoffice.sales.cases.show', $neighbours['next']) }}" class="bo-btn bo-btn--ghost" rel="next">{{ __('crm.case.next') }} ›</a>
                @endif
            </div>
        @endif
    </div>

    @include('admin.pages.crm.partials.notices')

    {{-- Header: who, which product, where in the process. --}}
    <section class="bo-card bo-case__header" aria-labelledby="crm-case-name">
        <div class="bo-case__identity">
            <div class="bo-chips">
                <span class="bo-case__number">{{ $case->case_number }}</span>
                @include('backoffice.partials.status-chip', ['case' => $case])
                @include('backoffice.partials.product-chip', ['product' => $case->product_type])
                <span class="bo-tag">{{ $case->process_type->label() }}</span>
                <span class="bo-tag">{{ $case->channel->label() }}</span>
                @if($case->language)
                    <span class="bo-tag" title="{{ __('crm.case.language') }}">{{ strtoupper($case->language) }}</span>
                @endif
            </div>
            <h1 id="crm-case-name" class="bo-case__name">{{ $case->customer_name ?? __('crm.case.title', ['number' => $case->case_number]) }}</h1>
            <div class="bo-case__meta">
                <span>{{ __('crm.case.follow_up') }}: <strong>{{ $followUp?->format('d.m.Y') ?? __('crm.case.no_follow_up') }}</strong></span>
                <span class="bo-inline bo-inline--tight">{{ __('crm.case.owner') }}: @include('backoffice.partials.avatar', ['name' => $case->owner?->name, 'size' => 'bo-avatar--sm']) <strong>{{ $case->owner?->name ?? __('crm.case.nobody') }}</strong></span>
                <span>{{ __('crm.case.received', ['date' => $case->created_at?->format('d.m.Y H:i')]) }}</span>
            </div>
        </div>

        <details class="bo-case__edit" @if($editErrors) open @endif>
            <summary class="bo-btn bo-btn--ghost">{{ __('crm.case.edit') }} <span class="bo-caret" aria-hidden="true"></span></summary>
            <div class="bo-case__edit-body">
                <form method="POST" action="{{ route('backoffice.sales.cases.status', $case) }}" class="bo-form-row">
                    @csrf
                    <label class="bo-field">
                        <span>{{ __('crm.case.status') }}</span>
                        <select id="crm-status" name="status" class="form-select">
                            @foreach($statuses as $status)
                                <option value="{{ $status->value }}" @selected(old('status', $case->status->value) === $status->value)>{{ $status->label($case->product_type) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="bo-field bo-field--wide">
                        <span>{{ __('crm.case.lost_reason') }}</span>
                        <input id="crm-lost-reason" type="text" name="lost_reason" maxlength="1000" value="{{ old('lost_reason') }}" class="form-control">
                    </label>
                    <button class="bo-btn bo-btn--primary">{{ __('crm.case.save') }}</button>
                </form>
                <form method="POST" action="{{ route('backoffice.sales.cases.owner', $case) }}" class="bo-form-row">
                    @csrf
                    <label class="bo-field">
                        <span>{{ __('crm.case.owner') }}</span>
                        <select id="crm-owner" name="owner_id" class="form-select">
                            <option value="">{{ __('crm.case.nobody') }}</option>
                            @foreach($employees as $employee)
                                <option value="{{ $employee->id }}" @selected($case->owner_id === $employee->id)>{{ $employee->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="bo-btn bo-btn--ghost">{{ __('crm.case.save') }}</button>
                </form>
                <p class="bo-hint">{{ __('crm.case.edit_hint') }}</p>
            </div>
        </details>

        <div class="bo-process">
            <div class="bo-process__label">{{ __('crm.case.process') }}</div>
            <ol class="bo-process__steps" style="--steps: {{ max(count($flow), 1) }}">
                @foreach($flow as $index => $step)
                    <li class="bo-process__step {{ $index < $stepIndex ? 'is-done' : '' }} {{ $index === $stepIndex ? 'is-current' : '' }}" @if($index === $stepIndex) aria-current="step" @endif>
                        <span class="bo-process__bar"></span>
                        <span class="bo-process__name">{{ $step->label($case->product_type) }}</span>
                    </li>
                @endforeach
            </ol>
            @if($case->status === CaseStatus::Closed)
                <div class="bo-banner bo-banner--success">{{ __('crm.case.closed_banner') }}</div>
            @elseif($case->status === CaseStatus::Lost)
                <div class="bo-banner">{{ $case->lost_reason ? __('crm.case.lost_banner', ['reason' => $case->lost_reason]) : __('crm.case.lost_banner_no_reason') }}</div>
            @endif
            @if($case->linkedCase)
                <div class="bo-hint">{{ __('crm.case.linked_case') }}: <a href="{{ route('backoffice.sales.cases.show', $case->linkedCase) }}">{{ $case->linkedCase->case_number }}</a></div>
            @endif
        </div>
    </section>

    {{-- Next step box (D11): the task only, plus Done and the follow-up quick picks. --}}
    <section class="bo-card bo-next {{ $nextTag ? 'bo-next--'.$tagStyle[$nextTag] : '' }}" aria-labelledby="crm-next-step">
        <div class="bo-next__row">
            <div class="bo-next__main">
                <h2 class="bo-next__label" id="crm-next-step">{{ __('crm.case.next_step') }}</h2>
                @if($task)
                    <div class="bo-inline">
                        @if($nextTag)<span class="bo-flag bo-flag--{{ $tagStyle[$nextTag] }}">{{ __('crm.today.priority.'.$nextTag) }}</span>@endif
                        <span class="bo-next__todo">{{ $task->text }}</span>
                    </div>
                @else
                    <div class="bo-next__todo bo-muted">{{ __('crm.case.no_open_step') }}</div>
                @endif
                <div class="bo-next__context">{{ __('crm.case.follow_up') }}: {{ $followUp?->format('d.m.Y') ?? __('crm.case.follow_up_none_short') }}</div>
            </div>
            <div class="bo-next__actions">
                @if($task)
                    <form method="POST" action="{{ route('backoffice.sales.cases.task-done', [$case, $task->key]) }}">
                        @csrf
                        <button class="bo-btn bo-btn--success">✓ {{ __('crm.case.done') }}</button>
                    </form>
                @endif
                @if($case->customer_email)
                    <a href="#emails" class="bo-btn bo-btn--ghost" data-bo-open="crm-mail-compose">{{ __('crm.case.write_email') }}</a>
                @endif
            </div>
        </div>
        @if($case->status->isOpen())
            <div class="bo-next__followup">
                @foreach($followUpPicks as $pick)
                    <form method="POST" action="{{ route('backoffice.sales.cases.follow-up', $case) }}">
                        @csrf
                        <input type="hidden" name="pick" value="{{ $pick }}">
                        <button class="bo-pill">{{ __('crm.case.follow_up_picks.'.$pick) }}</button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('backoffice.sales.cases.follow-up', $case) }}" class="bo-inline bo-inline--tight">
                    @csrf
                    <input type="hidden" name="pick" value="date">
                    <label class="visually-hidden" for="crm-follow-up-date">{{ __('crm.case.follow_up_date') }}</label>
                    <input id="crm-follow-up-date" type="date" name="date" min="{{ now()->toDateString() }}" value="{{ $followUp?->toDateString() }}" class="form-control form-control-sm bo-date" required>
                    <button class="bo-pill">{{ __('crm.case.follow_up_set') }}</button>
                </form>
                @if($followUp)
                    <form method="POST" action="{{ route('backoffice.sales.cases.follow-up', $case) }}">
                        @csrf
                        <input type="hidden" name="pick" value="none">
                        <button class="bo-link-btn">{{ __('crm.case.follow_up_clear') }}</button>
                    </form>
                @endif
            </div>
        @endif
    </section>

    @include($panel['view'])

    <section class="bo-card bo-section" aria-labelledby="crm-customer">
        <div class="bo-section__head"><h2 id="crm-customer" class="bo-section__title">{{ __('crm.case.customer_request') }}</h2></div>
        <dl class="bo-facts">
            <div><dt>{{ __('crm.case.name') }}</dt><dd class="bo-strong">{{ $case->customer_name ?? '–' }}</dd></div>
            <div><dt>{{ __('crm.case.email') }}</dt><dd>@if($case->customer_email)<a href="mailto:{{ $case->customer_email }}">{{ $case->customer_email }}</a>@else – @endif</dd></div>
            <div><dt>{{ __('crm.case.phone') }}</dt><dd>@if($case->customer_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $case->customer_phone) }}">{{ $case->customer_phone }}</a>@else – @endif</dd></div>
            <div><dt>{{ __('crm.case.language') }}</dt><dd>{{ $case->language ? __('crm.add.language.'.$case->language) : '–' }}</dd></div>
            <div><dt>{{ __('crm.case.guests') }}</dt><dd>{{ $case->guests ?? '–' }}</dd></div>
            <div><dt>{{ __('crm.case.travel') }}</dt><dd>{{ $case->travel_from?->format('d.m.Y') ?? '–' }}@if($case->travel_to) – {{ $case->travel_to->format('d.m.Y') }}@endif</dd></div>
            <div><dt>{{ __('crm.case.channel') }}</dt><dd>{{ $case->channel->label() }}</dd></div>
            <div><dt>{{ __('crm.case.created') }}</dt><dd>{{ $case->created_at?->format('d.m.Y H:i') }}</dd></div>
            @if($case->createdBy)
                <div><dt>{{ __('crm.case.created_by') }}</dt><dd>{{ $case->createdBy->name }}</dd></div>
            @endif
            @if($case->lost_reason)
                <div class="bo-facts__wide"><dt>{{ __('crm.case.lost_reason_shown') }}</dt><dd class="bo-prewrap">{{ $case->lost_reason }}</dd></div>
            @endif
        </dl>
        @if(! empty($case->request_details))
            <dl class="bo-facts bo-facts--divided">
                @foreach($case->request_details as $key => $value)
                    <div class="{{ is_string($value) && mb_strlen($value) > 60 ? 'bo-facts__wide' : '' }}">
                        <dt>{{ __('crm.case.details.'.$key) }}</dt>
                        <dd class="bo-prewrap">@if($value === true){{ __('crm.case.yes') }}@else{{ is_array($value) ? implode(', ', $value) : $value }}@endif</dd>
                    </div>
                @endforeach
            </dl>
        @endif
        @if($panel['detailsEditable'])
            <details class="bo-disclosure" @if($errors->hasAny(['customer_name', 'customer_email', 'customer_phone', 'listing_id', 'guests', 'travel_from', 'travel_to', 'language'])) open @endif>
                <summary>{{ __('crm.details.edit') }}</summary>
                <form method="POST" action="{{ route('backoffice.sales.cases.details', $case) }}" class="bo-form-grid">
                    @csrf
                    @foreach(['customer_name' => 'text', 'customer_email' => 'email', 'customer_phone' => 'text', 'listing_id' => 'number', 'guests' => 'number', 'travel_from' => 'date', 'travel_to' => 'date'] as $field => $type)
                        <label class="bo-field">
                            <span>{{ __('crm.details.fields.'.$field) }}</span>
                            <input id="crm-details-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $type === 'date' ? $case->{$field}?->format('Y-m-d') : $case->{$field}) }}" class="form-control">
                        </label>
                    @endforeach
                    <label class="bo-field">
                        <span>{{ __('crm.details.fields.language') }}</span>
                        <select id="crm-details-language" name="language" class="form-select">
                            <option value="">–</option>
                            @foreach(['de', 'en'] as $language)
                                <option value="{{ $language }}" @selected(old('language', $case->language) === $language)>{{ __('crm.add.language.'.$language) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="bo-form-grid__actions"><button class="bo-btn bo-btn--primary">{{ __('crm.case.save') }}</button></div>
                </form>
            </details>
        @endif
    </section>

    <section id="emails" class="bo-card bo-section" aria-labelledby="crm-mail">
        <div class="bo-section__head">
            <h2 id="crm-mail" class="bo-section__title">{{ __('crm.mail.heading') }}</h2>
        </div>
        @if($case->customer_email)
            <details id="crm-mail-compose" class="bo-compose" @if($errors->hasAny(['subject', 'body'])) open @endif>
                <summary class="bo-btn bo-btn--primary">+ {{ __('crm.mail.new') }}</summary>
                <div class="bo-compose__body">
                    <form method="POST" action="{{ route('backoffice.sales.cases.email', $case) }}" class="bo-compose__form">
                        @csrf
                        <div class="bo-compose__to"><span class="bo-muted">{{ __('crm.mail.to') }}:</span> <strong>{{ $case->customer_name }}</strong> · {{ $case->customer_email }}</div>
                        <div class="bo-hint">{{ __('crm.mail.reply_to', ['email' => config('crm.reply_to')]) }}</div>
                        <label class="bo-field">
                            <span>{{ __('crm.mail.subject') }}</span>
                            <input id="crm-mail-subject" type="text" name="subject" maxlength="200" value="{{ old('subject') }}" class="form-control" required data-bo-preview="subject">
                        </label>
                        <label class="bo-field">
                            <span>{{ __('crm.mail.body') }}</span>
                            <textarea id="crm-mail-body" name="body" rows="8" class="form-control" required data-bo-preview="body">{{ old('body') }}</textarea>
                        </label>
                        @if($panel['takesSuggestions'])
                            <label class="bo-check">
                                <input id="crm-mail-suggestions" type="checkbox" name="suggestions" value="1" class="form-check-input" @checked(old('suggestions'))>
                                <span>{{ __('crm.mail.suggestions') }}</span>
                            </label>
                        @endif
                        <div class="bo-form-actions"><button class="bo-btn bo-btn--primary">{{ __('crm.mail.send') }}</button></div>
                    </form>
                    <div class="bo-mail-preview" role="region" aria-label="{{ __('crm.mail.preview') }}">
                        <div class="bo-mail-preview__subject">{{ __('crm.mail.preview') }} · <strong data-bo-preview-target="subject">{{ old('subject') }}</strong></div>
                        <div class="bo-mail-preview__frame">
                            <div class="bo-mail-preview__brand">CATCH A GUIDE</div>
                            <div class="bo-mail-preview__text" data-bo-preview-target="body">{{ old('body') }}</div>
                        </div>
                    </div>
                </div>
            </details>
            @php($mails = $timeline->where('kind', 'email'))
            @if($mails->isEmpty())
                <p class="bo-hint">{{ __('crm.mail.none_yet') }}</p>
            @else
                <ul class="bo-maillist">
                    @foreach($mails as $mail)
                        <li>
                            <span class="bo-kind bo-kind--event">{{ __('crm.activity.type.email') }}</span>
                            <span class="bo-strong">{{ $mail['title'] }}</span>
                            <span class="bo-muted bo-ellipsis">{{ $mail['body'] }}</span>
                            <span class="bo-feed__time">{{ $mail['at']?->format('d.m.Y H:i') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @else
            <p class="bo-hint">{{ __('crm.mail.errors.no_email') }}</p>
        @endif
    </section>

    <section class="bo-card bo-section" aria-labelledby="crm-activity">
        <div class="bo-section__head"><h2 id="crm-activity" class="bo-section__title">{{ __('crm.case.activity') }}</h2></div>
        <form method="POST" action="{{ route('backoffice.sales.cases.note', $case) }}" class="bo-comment">
            @csrf
            <label class="visually-hidden" for="crm-note-body">{{ __('crm.case.note_text') }}</label>
            <textarea id="crm-note-body" name="body" rows="3" class="form-control" placeholder="{{ __('crm.case.note_placeholder') }}" required>{{ old('body') }}</textarea>
            <div class="bo-comment__actions">
                <label class="visually-hidden" for="crm-note-type">{{ __('crm.activity.type.note') }}</label>
                <select id="crm-note-type" name="type" class="form-select bo-select-auto">
                    <option value="note" @selected(old('type') === 'note')>{{ __('crm.activity.type.note') }}</option>
                    <option value="call" @selected(old('type') === 'call')>{{ __('crm.activity.type.call') }}</option>
                </select>
                <button class="bo-btn bo-btn--primary">{{ __('crm.case.add_note') }}</button>
            </div>
        </form>

        @if($timeline->isEmpty())
            <p class="bo-hint">{{ __('crm.case.activity_empty') }}</p>
        @else
            <ol class="bo-feed">
                @foreach($timeline as $entry)
                    @php($kind = in_array($entry['kind'], ['note', 'call'], true) ? 'comment' : ($entry['kind'] === 'email' ? 'event' : 'change'))
                    <li class="bo-feed__item">
                        @include('backoffice.partials.avatar', ['name' => $entry['who']])
                        <div class="bo-feed__main">
                            <div class="bo-feed__meta">
                                <span class="bo-strong">{{ $entry['who'] ?? __('crm.case.system') }}</span>
                                <span class="bo-kind bo-kind--{{ $kind }}">{{ __('crm.activity.type.'.$entry['kind']) }}</span>
                                <span class="bo-feed__time">{{ $entry['at']?->format('d.m.Y H:i') }}</span>
                            </div>
                            <div class="bo-feed__title">{{ $entry['title'] }}</div>
                            @if($entry['body'])
                                <div class="bo-feed__text bo-feed__text--{{ $kind }}">{{ $entry['body'] }}</div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</div>
@endsection

@push('js_after')
<script>
    (function () {
        document.querySelectorAll('[data-bo-open]').forEach(function (link) {
            link.addEventListener('click', function () {
                var target = document.getElementById(link.getAttribute('data-bo-open'));
                if (target) { target.open = true; }
            });
        });
        document.querySelectorAll('[data-bo-preview]').forEach(function (field) {
            var target = document.querySelector('[data-bo-preview-target="' + field.getAttribute('data-bo-preview') + '"]');
            if (!target) { return; }
            var sync = function () { target.textContent = field.value; };
            field.addEventListener('input', sync);
            sync();
        });
    })();
</script>
@endpush
