@extends('admin.layouts.app')
@use('App\Enums\Crm\CaseStatus')

{{-- Backoffice › Sales › All requests, laid out like the CRM mockup's list (EnRequests). --}}

@section('title', __('crm.list.heading'))

@php
    $current = $filters['status'] ?? null;
    $sort = $filters['sort'] ?? null;
    $dir = ($filters['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
    $url = fn (array $changes) => route('backoffice.sales.cases.index', array_filter(array_merge(request()->except('page'), $changes), fn ($value) => $value !== null && $value !== ''));
    $pills = array_merge(
        [['key' => 'open', 'label' => __('crm.list.open')]],
        array_map(fn (CaseStatus $status) => ['key' => $status->value, 'label' => $status->label()], array_values(array_filter(CaseStatus::cases(), fn (CaseStatus $status) => $status->isOpen()))),
        [['key' => CaseStatus::Closed->value, 'label' => CaseStatus::Closed->label(), 'archive' => true], ['key' => CaseStatus::Lost->value, 'label' => CaseStatus::Lost->label(), 'archive' => true]],
    );
    $columns = ['case' => 'case', 'customer' => 'customer', 'product' => 'product_request', 'travel' => 'travel', 'status' => 'status', 'follow_up' => 'follow_up', 'owner' => 'owner'];
    $hasFilter = collect($filters)->except(['status', 'sort', 'dir'])->filter(fn ($value) => filled($value))->isNotEmpty();
    $today = today();
@endphp

@section('content')
<div class="bo-page bo-list">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('crm.list.heading') }}</h1>
            <p class="bo-page__sub">{{ __('crm.list.subheading') }}</p>
        </div>
        <a href="{{ route('backoffice.sales.cases.create') }}" class="bo-btn bo-btn--primary bo-btn--lg">+ {{ __('crm.menu.add') }}</a>
    </div>

    @include('admin.pages.crm.partials.notices')

    <section class="bo-card bo-filters" aria-label="{{ __('crm.list.filter') }}">
        <nav class="bo-filters__pills" aria-label="{{ __('crm.list.status_label') }}">
            <span class="bo-filters__label">{{ __('crm.list.status_label') }}</span>
            @foreach($pills as $pill)
                @if($pill['key'] === CaseStatus::Closed->value)<span class="bo-filters__sep" aria-hidden="true"></span>@endif
                <a href="{{ $url(['status' => $pill['key']]) }}"
                   class="bo-filter-pill {{ ! empty($pill['archive']) ? 'bo-filter-pill--archive' : '' }} {{ $current === $pill['key'] ? 'is-on' : '' }}"
                   @if($current === $pill['key']) aria-current="page" @endif>
                    {{ $pill['label'] }} <span class="bo-filter-pill__count">{{ $statusCounts[$pill['key']] ?? 0 }}</span>
                </a>
            @endforeach
            <a href="{{ $url(['status' => 'all']) }}" class="bo-filter-pill bo-filter-pill--archive {{ $current === null ? 'is-on' : '' }}" @if($current === null) aria-current="page" @endif>{{ __('crm.list.all_statuses') }} <span class="bo-filter-pill__count">{{ array_sum(array_diff_key($statusCounts, ['open' => 0])) }}</span></a>
        </nav>

        <form method="GET" class="bo-filters__row">
            <input type="hidden" name="status" value="{{ $current ?? 'all' }}">
            @if($sort)<input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="dir" value="{{ $dir }}">@endif
            <label class="bo-field">
                <span>{{ __('crm.list.product') }}</span>
                <select id="crm-product" name="product" class="form-select" data-bo-autosubmit>
                    <option value="">{{ __('crm.list.all_products') }}</option>
                    @foreach($products as $product)
                        <option value="{{ $product->value }}" @selected(($filters['product'] ?? '') === $product->value)>{{ $product->label() }} ({{ $optionCounts['product'][$product->value] ?? 0 }})</option>
                    @endforeach
                </select>
            </label>
            <label class="bo-field">
                <span>{{ __('crm.list.travel_period') }}</span>
                <select id="crm-travel" name="travel" class="form-select" data-bo-autosubmit>
                    <option value="">{{ __('crm.list.all_periods') }}</option>
                    @foreach($travelFilters as $key)
                        <option value="{{ $key }}" @selected(($filters['travel'] ?? '') === $key)>{{ __('crm.list.travel_filter.'.$key) }} ({{ $optionCounts['travel'][$key] ?? 0 }})</option>
                    @endforeach
                </select>
            </label>
            <label class="bo-field">
                <span>{{ __('crm.list.channel') }}</span>
                <select id="crm-channel" name="channel" class="form-select" data-bo-autosubmit>
                    <option value="">{{ __('crm.list.all_sources') }}</option>
                    @foreach($channels as $channel)
                        <option value="{{ $channel->value }}" @selected(($filters['channel'] ?? '') === $channel->value)>{{ $channel->label() }} ({{ $optionCounts['channel'][$channel->value] ?? 0 }})</option>
                    @endforeach
                </select>
            </label>
            <label class="bo-field">
                <span>{{ __('crm.list.owner') }}</span>
                <select id="crm-owner" name="owner" class="form-select" data-bo-autosubmit>
                    <option value="">{{ __('crm.list.all_owners') }}</option>
                    <option value="me" @selected(($filters['owner'] ?? '') === 'me')>{{ __('crm.list.owner_me') }} ({{ $optionCounts['owner']['me'] ?? 0 }})</option>
                    <option value="none" @selected(($filters['owner'] ?? '') === 'none')>{{ __('crm.list.owner_none') }} ({{ $optionCounts['owner']['none'] ?? 0 }})</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((string) ($filters['owner'] ?? '') === (string) $employee->id)>{{ $employee->name }} ({{ $optionCounts['owner'][$employee->id] ?? 0 }})</option>
                    @endforeach
                </select>
            </label>
            <label class="bo-field">
                <span>{{ __('crm.list.follow_up') }}</span>
                <select id="crm-follow-up" name="follow_up" class="form-select" data-bo-autosubmit>
                    <option value="">{{ __('crm.list.all_follow_ups') }}</option>
                    @foreach($followUpFilters as $key)
                        <option value="{{ $key }}" @selected(($filters['follow_up'] ?? '') === $key)>{{ __('crm.list.follow_up_filter.'.$key) }} ({{ $optionCounts['follow_up'][$key] ?? 0 }})</option>
                    @endforeach
                </select>
            </label>
            @if($wrapUpCounts !== [])
                <label class="bo-field bo-field--wrap-up">
                    <span>{{ __('crm.list.wrap_up') }}</span>
                    <select id="crm-wrap-up" name="wrap_up" class="form-select" data-bo-autosubmit>
                        <option value="">{{ __('crm.list.wrap_up_filter.all') }} ({{ $wrapUpCounts['all'] }})</option>
                        @foreach($wrapUpFilters as $key)
                            <option value="{{ $key }}" @selected(($filters['wrap_up'] ?? '') === $key)>{{ __('crm.list.wrap_up_filter.'.$key) }} ({{ $wrapUpCounts[$key] }})</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="bo-field bo-field--wide">
                <span>{{ __('crm.list.search') }}</span>
                <input id="crm-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('crm.list.search_placeholder') }}">
            </label>
            <button class="bo-btn bo-btn--ghost">{{ __('crm.list.filter') }}</button>
            @if($hasFilter)
                <a href="{{ route('backoffice.sales.cases.index', ['status' => $current ?? 'all']) }}" class="bo-link-btn bo-link-btn--primary">{{ __('crm.list.reset') }}</a>
            @endif
        </form>
    </section>

    <section class="bo-card bo-card--flush" aria-label="{{ __('crm.list.heading') }}">
        <div class="bo-caselist-wrap">
            <div class="bo-caselist" role="table" aria-label="{{ __('crm.list.heading') }}">
                <div class="bo-caselist__head" role="row">
                    @foreach($columns as $key => $label)
                        @php
                            $on = $sort === $key;
                        @endphp
                        <span role="columnheader" aria-sort="{{ $on ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                            <a href="{{ $url(['sort' => $key, 'dir' => $on && $dir === 'asc' ? 'desc' : 'asc']) }}" class="bo-sort {{ $on ? 'is-on' : '' }}">
                                {{ __('crm.list.'.$label) }} <span aria-hidden="true">{{ $on ? ($dir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                            </a>
                        </span>
                    @endforeach
                    <span></span>
                </div>
                @forelse($cases as $case)
                    @php
                        $followUp = $case->follow_up_date;
                        $open = $case->status->isOpen();
                        $overdue = $open && $followUp !== null && $followUp->lt($today);
                        $dueToday = $open && $followUp !== null && $followUp->isSameDay($today);
                    @endphp
                    <a href="{{ route('backoffice.sales.cases.show', $case) }}" class="bo-caselist__row" role="row" aria-label="{{ __('crm.list.open_case', ['number' => $case->case_number, 'name' => $case->customer_name ?? '–']) }}">
                        <span class="bo-caselist__no">{{ $case->case_number }}</span>
                        <span class="bo-caselist__name">{{ $case->customer_name ?? '–' }}</span>
                        <span class="bo-caselist__product">
                            @include('backoffice.partials.product-chip', ['product' => $case->product_type])
                            @php
                                $requestText = $case->request_details['request'] ?? $case->customer_email ?? $case->customer_phone;
                                $listingTitle = $listingTitles[$case->id] ?? null;
                            @endphp
                            <span class="bo-caselist__text" @if($listingTitle && filled($requestText)) title="{{ $requestText }}" @endif>{{ $listingTitle ?? $requestText }}</span>
                        </span>
                        <span class="bo-caselist__date">{{ $case->travel_from?->format('d.m.Y') ?? '–' }}@if($case->travel_from && $case->travel_to && ! $case->travel_to->isSameDay($case->travel_from)) – {{ $case->travel_to->format('d.m.Y') }}@endif</span>
                        <span>@include('backoffice.partials.status-chip', ['case' => $case])</span>
                        <span @class(['bo-caselist__follow', 'is-overdue' => $overdue, 'is-today' => $dueToday])>
                            @if(! $open)
                                {{ $case->status === CaseStatus::Lost ? ($case->lost_reason ?: '–') : '–' }}
                            @elseif($overdue)
                                {{ __('crm.list.overdue_since', ['date' => $followUp->format('d.m.')]) }}
                            @elseif($dueToday)
                                {{ __('crm.list.due_today') }}
                            @else
                                {{ $followUp?->format('d.m.Y') ?? '–' }}
                            @endif
                        </span>
                        <span>@include('backoffice.partials.avatar', ['name' => $case->owner?->name])</span>
                        <span class="bo-caselist__go" aria-hidden="true">›</span>
                    </a>
                @empty
                    <p class="bo-empty">{{ __('crm.list.empty') }}</p>
                @endforelse
            </div>
        </div>
        <div class="bo-caselist__foot">
            <span>{{ __('crm.list.count', ['count' => $cases->total()]) }}</span>
            @if($cases->hasPages())
                <div class="bo-pager">{{ $cases->onEachSide(1)->links() }}</div>
            @endif
        </div>
    </section>
</div>
@endsection

@push('js_after')
<script>
    document.querySelectorAll('[data-bo-autosubmit]').forEach(function (select) {
        select.addEventListener('change', function () { select.form.submit(); });
    });
</script>
@endpush
