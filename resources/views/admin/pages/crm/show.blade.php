@extends('admin.layouts.app')
@use('App\Enums\Crm\CaseStatus')

@section('title', __('crm.case.title', ['number' => $case->case_number]))

@section('content')
<div class="side-app">
    <div class="main-container container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <a href="{{ route('backoffice.sales.cases.index') }}" class="small"><i class="fe fe-arrow-left me-1"></i>{{ __('crm.case.back') }}</a>
                <h1 class="page-title mb-1">{{ __('crm.case.title', ['number' => $case->case_number]) }}</h1>
                <div class="d-flex flex-wrap align-items-center gap-2 small">
                    <span class="badge bg-light text-dark">{{ $case->product_type->label() }} · {{ $case->process_type->label() }}</span>
                    @include('admin.pages.crm.partials.status-badge', ['case' => $case])
                    <span class="text-muted">{{ __('crm.case.follow_up') }}: {{ $case->follow_up_date?->format('d.m.Y') ?? __('crm.case.no_follow_up') }}</span>
                    <span class="text-muted">{{ __('crm.case.owner') }}: {{ $case->owner?->name ?? __('crm.case.nobody') }}</span>
                </div>
            </div>
        </div>

        @include('admin.pages.crm.partials.notices')

        <div class="row">
            <div class="col-12 col-xl-8">
                {{-- Next step box (D11): the task only, plus Done and the follow-up quick picks. --}}
                <section class="card" aria-labelledby="crm-next-step">
                    <div class="card-header"><h2 id="crm-next-step" class="card-title mb-0">{{ __('crm.case.next_step') }}</h2></div>
                    <div class="card-body">
                        @if($task)
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div>
                                    @if($task->immediate)<span class="badge bg-danger me-1">{{ __('crm.today.priority.immediate') }}</span>@endif
                                    <strong>{{ $task->text }}</strong>
                                </div>
                                <form method="POST" action="{{ route('backoffice.sales.cases.task-done', [$case, $task->key]) }}">
                                    @csrf
                                    <button class="btn btn-success btn-sm"><i class="fe fe-check me-1"></i>{{ __('crm.case.done') }}</button>
                                </form>
                            </div>
                        @else
                            <p class="text-muted mb-3">{{ __('crm.case.no_open_step') }}</p>
                        @endif

                        @if($case->status->isOpen())
                            <div class="d-flex flex-wrap align-items-end gap-2">
                                @foreach($followUpPicks as $pick)
                                    <form method="POST" action="{{ route('backoffice.sales.cases.follow-up', $case) }}">
                                        @csrf
                                        <input type="hidden" name="pick" value="{{ $pick }}">
                                        <button class="btn btn-outline-primary btn-sm">{{ __('crm.case.follow_up_picks.'.$pick) }}</button>
                                    </form>
                                @endforeach
                                <form method="POST" action="{{ route('backoffice.sales.cases.follow-up', $case) }}" class="d-flex align-items-end gap-1">
                                    @csrf
                                    <input type="hidden" name="pick" value="date">
                                    <div>
                                        <label class="form-label small mb-1" for="crm-follow-up-date">{{ __('crm.case.follow_up_date') }}</label>
                                        <input id="crm-follow-up-date" type="date" name="date" min="{{ now()->toDateString() }}" value="{{ $case->follow_up_date?->toDateString() }}" class="form-control form-control-sm" required>
                                    </div>
                                    <button class="btn btn-outline-primary btn-sm">{{ __('crm.case.follow_up_set') }}</button>
                                </form>
                                @if($case->follow_up_date)
                                    <form method="POST" action="{{ route('backoffice.sales.cases.follow-up', $case) }}">
                                        @csrf
                                        <input type="hidden" name="pick" value="none">
                                        <button class="btn btn-link btn-sm text-muted">{{ __('crm.case.follow_up_clear') }}</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                </section>

                <section class="card" aria-labelledby="crm-customer">
                    <div class="card-header"><h2 id="crm-customer" class="card-title mb-0">{{ __('crm.case.customer') }}</h2></div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">{{ __('crm.case.name') }}</dt><dd class="col-sm-8">{{ $case->customer_name ?? '–' }}</dd>
                            <dt class="col-sm-4">{{ __('crm.case.email') }}</dt><dd class="col-sm-8">@if($case->customer_email)<a href="mailto:{{ $case->customer_email }}">{{ $case->customer_email }}</a>@else – @endif</dd>
                            <dt class="col-sm-4">{{ __('crm.case.phone') }}</dt><dd class="col-sm-8">{{ $case->customer_phone ?? '–' }}</dd>
                            <dt class="col-sm-4">{{ __('crm.case.language') }}</dt><dd class="col-sm-8">{{ $case->language ? __('crm.add.language.'.$case->language) : '–' }}</dd>
                            <dt class="col-sm-4">{{ __('crm.case.guests') }}</dt><dd class="col-sm-8">{{ $case->guests ?? '–' }}</dd>
                            <dt class="col-sm-4">{{ __('crm.case.travel') }}</dt>
                            <dd class="col-sm-8">{{ $case->travel_from?->format('d.m.Y') ?? '–' }}@if($case->travel_to) – {{ $case->travel_to->format('d.m.Y') }}@endif</dd>
                            @foreach(($case->request_details ?? []) as $key => $value)
                                <dt class="col-sm-4">{{ __('crm.case.details.'.$key) }}</dt>
                                <dd class="col-sm-8 text-break">@if($value === true){{ __('crm.case.yes') }}@else{!! nl2br(e($value)) !!}@endif</dd>
                            @endforeach
                        </dl>
                        @if($panel['detailsEditable'])
                            <details class="mt-3" @if($errors->hasAny(['customer_name', 'customer_email', 'customer_phone', 'travel_to'])) open @endif>
                                <summary class="mb-2">{{ __('crm.details.edit') }}</summary>
                                <form method="POST" action="{{ route('backoffice.sales.cases.details', $case) }}" class="row g-2">
                                    @csrf
                                    @foreach(['customer_name' => 'text', 'customer_email' => 'email', 'customer_phone' => 'text', 'listing_id' => 'number', 'guests' => 'number', 'travel_from' => 'date', 'travel_to' => 'date'] as $field => $type)
                                        <div class="col-6 col-md-4">
                                            <label class="form-label small mb-1" for="crm-details-{{ $field }}">{{ __('crm.details.fields.'.$field) }}</label>
                                            <input id="crm-details-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, in_array($type, ['date'], true) ? $case->{$field}?->format('Y-m-d') : $case->{$field}) }}" class="form-control form-control-sm">
                                        </div>
                                    @endforeach
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small mb-1" for="crm-details-language">{{ __('crm.details.fields.language') }}</label>
                                        <select id="crm-details-language" name="language" class="form-select form-select-sm">
                                            <option value="">–</option>
                                            @foreach(['de', 'en'] as $language)
                                                <option value="{{ $language }}" @selected(old('language', $case->language) === $language)>{{ __('crm.add.language.'.$language) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12"><button class="btn btn-primary btn-sm">{{ __('crm.case.save') }}</button></div>
                                </form>
                            </details>
                        @endif
                    </div>
                </section>

                @include($panel['view'])

                <section class="card" aria-labelledby="crm-mail">
                    <div class="card-header"><h2 id="crm-mail" class="card-title mb-0">{{ __('crm.mail.heading') }}</h2></div>
                    <div class="card-body">
                        @if($case->customer_email)
                            <details @if($errors->hasAny(['subject', 'body'])) open @endif>
                                <summary class="mb-2">{{ __('crm.mail.write', ['email' => $case->customer_email]) }}</summary>
                                <form method="POST" action="{{ route('backoffice.sales.cases.email', $case) }}">
                                    @csrf
                                    <label class="form-label small mb-1" for="crm-mail-subject">{{ __('crm.mail.subject') }}</label>
                                    <input id="crm-mail-subject" type="text" name="subject" maxlength="200" value="{{ old('subject') }}" class="form-control form-control-sm mb-2" required>
                                    <label class="form-label small mb-1" for="crm-mail-body">{{ __('crm.mail.body') }}</label>
                                    <textarea id="crm-mail-body" name="body" rows="8" class="form-control form-control-sm mb-2" required>{{ old('body') }}</textarea>
                                    @if($panel['takesSuggestions'])
                                        <div class="form-check mb-2">
                                            <input id="crm-mail-suggestions" type="checkbox" name="suggestions" value="1" class="form-check-input" @checked(old('suggestions'))>
                                            <label class="form-check-label small" for="crm-mail-suggestions">{{ __('crm.mail.suggestions') }}</label>
                                        </div>
                                    @endif
                                    <p class="small text-muted mb-2">{{ __('crm.mail.reply_to', ['email' => config('crm.reply_to')]) }}</p>
                                    <button class="btn btn-primary btn-sm"><i class="fe fe-send me-1"></i>{{ __('crm.mail.send') }}</button>
                                </form>
                            </details>
                        @else
                            <p class="text-muted mb-0">{{ __('crm.mail.errors.no_email') }}</p>
                        @endif
                    </div>
                </section>

                <section class="card" aria-labelledby="crm-activity">
                    <div class="card-header"><h2 id="crm-activity" class="card-title mb-0">{{ __('crm.case.activity') }}</h2></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('backoffice.sales.cases.note', $case) }}" class="mb-4">
                            @csrf
                            <div class="row g-2 align-items-start">
                                <div class="col-12 col-md-2">
                                    <label class="visually-hidden" for="crm-note-type">{{ __('crm.activity.type.note') }}</label>
                                    <select id="crm-note-type" name="type" class="form-select form-select-sm">
                                        <option value="note" @selected(old('type') === 'note')>{{ __('crm.activity.type.note') }}</option>
                                        <option value="call" @selected(old('type') === 'call')>{{ __('crm.activity.type.call') }}</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-8">
                                    <label class="visually-hidden" for="crm-note-body">{{ __('crm.case.note_text') }}</label>
                                    <textarea id="crm-note-body" name="body" rows="2" class="form-control form-control-sm" placeholder="{{ __('crm.case.note_placeholder') }}" required>{{ old('body') }}</textarea>
                                </div>
                                <div class="col-12 col-md-2"><button class="btn btn-primary btn-sm w-100">{{ __('crm.case.add_note') }}</button></div>
                            </div>
                        </form>

                        @forelse($timeline as $entry)
                            <div class="d-flex gap-3 border-top py-2">
                                <div class="text-muted small text-nowrap">{{ $entry['at']?->format('d.m.Y H:i') }}</div>
                                <div class="flex-grow-1">
                                    <div><strong>{{ $entry['title'] }}</strong> <span class="text-muted small">· {{ $entry['who'] ?? __('crm.case.system') }}</span></div>
                                    @if($entry['body'])<div class="text-break">{!! nl2br(e($entry['body'])) !!}</div>@endif
                                </div>
                            </div>
                        @empty
                            <p class="text-muted mb-0">{{ __('crm.case.activity_empty') }}</p>
                        @endforelse
                    </div>
                </section>
            </div>

            <div class="col-12 col-xl-4">
                <section class="card" aria-labelledby="crm-edit">
                    <div class="card-header"><h2 id="crm-edit" class="card-title mb-0">{{ __('crm.case.edit') }}</h2></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('backoffice.sales.cases.status', $case) }}" class="mb-4">
                            @csrf
                            <label class="form-label small mb-1" for="crm-status">{{ __('crm.case.status') }}</label>
                            <select id="crm-status" name="status" class="form-select form-select-sm mb-2">
                                @foreach($statuses as $status)
                                    <option value="{{ $status->value }}" @selected(old('status', $case->status->value) === $status->value)>{{ $status->label($case->product_type) }}</option>
                                @endforeach
                            </select>
                            <label class="form-label small mb-1" for="crm-lost-reason">{{ __('crm.case.lost_reason') }}</label>
                            <textarea id="crm-lost-reason" name="lost_reason" rows="2" class="form-control form-control-sm mb-2">{{ old('lost_reason') }}</textarea>
                            <button class="btn btn-primary btn-sm">{{ __('crm.case.save') }}</button>
                        </form>

                        <form method="POST" action="{{ route('backoffice.sales.cases.owner', $case) }}">
                            @csrf
                            <label class="form-label small mb-1" for="crm-owner">{{ __('crm.case.owner') }}</label>
                            <div class="d-flex gap-1">
                                <select id="crm-owner" name="owner_id" class="form-select form-select-sm">
                                    <option value="">{{ __('crm.case.nobody') }}</option>
                                    @foreach($employees as $employee)
                                        <option value="{{ $employee->id }}" @selected($case->owner_id === $employee->id)>{{ $employee->name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-outline-primary btn-sm">{{ __('crm.case.save') }}</button>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="card" aria-labelledby="crm-facts">
                    <div class="card-header"><h2 id="crm-facts" class="card-title mb-0">{{ __('crm.case.request') }}</h2></div>
                    <div class="card-body">
                        <dl class="row mb-0 small">
                            <dt class="col-5">{{ __('crm.case.channel') }}</dt><dd class="col-7">{{ $case->channel->label() }}</dd>
                            <dt class="col-5">{{ __('crm.case.created') }}</dt><dd class="col-7">{{ $case->created_at?->format('d.m.Y H:i') }}</dd>
                            @if($case->createdBy)
                                <dt class="col-5">{{ __('crm.case.created_by') }}</dt><dd class="col-7">{{ $case->createdBy->name }}</dd>
                            @endif
                            @if($case->status === CaseStatus::Lost && $case->lost_reason)
                                <dt class="col-5">{{ __('crm.case.lost_reason_shown') }}</dt><dd class="col-7 text-break">{{ $case->lost_reason }}</dd>
                            @endif
                            @if($case->linkedCase)
                                <dt class="col-5">{{ __('crm.case.linked_case') }}</dt>
                                <dd class="col-7"><a href="{{ route('backoffice.sales.cases.show', $case->linkedCase) }}">{{ $case->linkedCase->case_number }}</a></dd>
                            @endif
                        </dl>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
