@extends('admin.layouts.app')

{{-- Backoffice › Sales › To do today, laid out like the CRM mockup (EnToday): one work list with filter chips and "Mine only". --}}

@section('title', __('crm.today.heading'))

@section('content')
<div class="bo-page">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('crm.today.heading') }}</h1>
            <p class="bo-page__sub">{{ now()->translatedFormat('D, d.m.Y') }} · {{ __('crm.today.subheading') }}</p>
        </div>
        <a href="{{ route('backoffice.sales.cases.create') }}" class="bo-btn bo-btn--primary bo-btn--lg">+ {{ __('crm.menu.add') }}</a>
    </div>

    @include('admin.pages.crm.partials.notices')

    <section class="bo-card bo-card--accent" aria-labelledby="crm-today-list">
        <div class="bo-card__head">
            <div class="bo-card__title-row">
                <h2 id="crm-today-list" class="bo-card__title">{{ __('crm.today.list_title') }}</h2>
                <span class="bo-card__meta">{{ trans_choice('crm.today.count', $counts['all'] ?? 0, ['count' => $counts['all'] ?? 0]) }}</span>
            </div>
            <a href="{{ route('backoffice.sales.today', array_filter(['filter' => $filter === 'all' ? null : $filter, 'mine' => $mine ? null : 1])) }}"
               class="bo-filter-pill {{ $mine ? 'is-on' : '' }}" title="{{ __('crm.today.mine_hint') }}" aria-pressed="{{ $mine ? 'true' : 'false' }}">
                {{ __('crm.today.mine') }}
            </a>
        </div>
        <nav class="bo-filters__pills bo-today__chips" aria-label="{{ __('crm.today.filter_label') }}">
            @foreach($filters as $key)
                <a href="{{ route('backoffice.sales.today', array_filter(['filter' => $key === 'all' ? null : $key, 'mine' => $mine ? 1 : null])) }}"
                   @class(['bo-filter-pill', 'is-on' => $filter === $key, 'is-empty' => $key !== 'all' && ($counts[$key] ?? 0) === 0])
                   @if($filter === $key) aria-current="page" @endif>
                    {{ __('crm.today.filter.'.$key) }}
                    <span @class(['bo-filter-pill__count', 'bo-filter-pill__count--alert' => $key === 'overdue' && ($counts[$key] ?? 0) > 0])>{{ $counts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        @if(collect($rows)->isEmpty())
            <p class="bo-empty bo-empty--success">✓ {{ __('crm.today.empty') }}</p>
        @else
            <div class="bo-caselist-wrap">
                <div class="bo-worklist" role="table" aria-labelledby="crm-today-list">
                    <div class="bo-worklist__head" role="row">
                        <span>{{ __('crm.list.case') }}</span><span>{{ __('crm.list.customer') }}</span><span>{{ __('crm.list.product') }}</span>
                        <span>{{ __('crm.today.task') }}</span><span>{{ __('crm.list.status') }}</span><span>{{ __('crm.list.owner') }}</span><span></span>
                    </div>
                    @foreach($rows as $row)
                        @include('backoffice.partials.today-row', ['row' => $row])
                    @endforeach
                </div>
            </div>
        @endif
    </section>
</div>
@endsection
