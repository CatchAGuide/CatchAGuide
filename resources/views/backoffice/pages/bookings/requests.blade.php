@use('Illuminate\Support\Str')
@extends('admin.layouts.app')

{{--
    Backoffice › Bookings › Camps / Trips ($kind = camp|trip): server-side filters and paging.
    Status menu, row actions, modals and scripts are shared with the old lists.
--}}

@php
    $folder = $kind === 'camp' ? 'camp-vacation-bookings' : 'trip-bookings';
    $tableId = $kind === 'camp' ? 'camp-vacation-bookings-datatable' : 'trip-bookings-datatable';
    $createModal = $kind === 'camp' ? '#manualCampVacationBookingModal' : '#manualTripBookingModal';
    $t = 'admin.backoffice.lists.requests.';
    $pills = [['key' => null, 'label' => __('admin.backoffice.lists.all'), 'count' => array_sum($statusCounts)]];
    foreach ($statusOptions as $value => $label) {
        $pills[] = ['key' => $value, 'label' => $label, 'count' => (int) ($statusCounts[$value] ?? 0)];
    }
    $total = (int) ($totals->total ?? 0);
    $won = (int) ($totals->won ?? 0);
    $lost = (int) ($totals->lost ?? 0);
@endphp

@section('title', __($t.'title_'.$kind))

@section('content')
<div class="bo-page bo-dlist-page">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __($t.'title_'.$kind) }}</h1>
            <p class="bo-page__sub">{{ __($t.'subheading_'.$kind) }}</p>
        </div>
        <button type="button" class="bo-btn bo-btn--primary bo-btn--lg" data-bs-toggle="modal" data-bs-target="{{ $createModal }}">+ {{ __($t.'create') }}</button>
    </div>

    <div class="bo-stat-row" role="list">
        <div class="bo-stat" role="listitem"><span class="bo-stat__label">{{ __($t.'stat_total') }}</span><span class="bo-stat__value">{{ $total }}</span></div>
        <div class="bo-stat" role="listitem"><span class="bo-stat__label">{{ __($t.'stat_booked') }}</span><span class="bo-stat__value bo-stat__value--ok">{{ $won }}</span></div>
        <div class="bo-stat" role="listitem"><span class="bo-stat__label">{{ __($t.'stat_lost') }}</span><span class="bo-stat__value">{{ $lost }}</span></div>
        <div class="bo-stat" role="listitem"><span class="bo-stat__label">{{ __($t.'stat_rate') }}</span><span class="bo-stat__value">{{ $won + $lost > 0 ? round($won / ($won + $lost) * 100) : 0 }} %</span></div>
    </div>

    @include('backoffice.partials.list.filters', [
        'filters' => $filters,
        'pills' => $pills,
        'placeholder' => __($t.'search_placeholder'),
    ])

    <section class="bo-card bo-card--flush" aria-label="{{ __($t.'title_'.$kind) }}">
        <div class="bo-dtable-wrap" id="{{ $tableId }}">
            <table class="bo-dtable bo-dtable--requests" data-bo-table="plain" data-bo-paginate="off">
                <thead>
                    <tr>
                        <th>{{ __('admin.backoffice.lists.col.request') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.guest') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.'.$kind) }}</th>
                        <th>{{ __('admin.backoffice.lists.col.travel') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.status') }}</th>
                        <th class="bo-dtable__actions-h"><span class="visually-hidden">{{ __('admin.backoffice.lists.col.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse($requests as $request)
                    @php
                        $thumb = $request->getSourceThumbnailUrl();
                        $title = $request->getSourceTitle();
                        $location = $request->getSourceLocation();
                        $front = $request->getSourceFrontUrl();
                        // The number often already carries its country code.
                        $phone = str_starts_with(trim((string) $request->phone), '+') ? trim((string) $request->phone) : trim(($request->phone_country_code ?? '').' '.($request->phone ?? ''));
                        $to = $request->preferred_date_to ?? null;
                    @endphp
                    <tr>
                        <td class="bo-dtable__id" data-label="{{ __('admin.backoffice.lists.col.request') }}">
                            <span class="bo-strong">#{{ $request->id }}</span>
                            <span class="bo-dtable__sub">{{ $request->created_at?->format('d.m.Y H:i') }}</span>
                        </td>
                        <td class="bo-dtable__who" data-label="{{ __('admin.backoffice.lists.col.guest') }}">
                            <span class="bo-strong bo-ellipsis">{{ $request->name ?: '–' }}</span>
                            @if($request->email)<a href="mailto:{{ $request->email }}" class="bo-dtable__sub bo-ellipsis">{{ $request->email }}</a>@endif
                            @if($phone !== '')<span class="bo-dtable__sub">{{ $phone }}</span>@endif
                        </td>
                        <td class="bo-dtable__what" data-label="{{ __('admin.backoffice.lists.col.'.$kind) }}">
                            <div class="bo-product">
                                @if($thumb)
                                    <img src="{{ $thumb }}" alt="" class="bo-product__thumb" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'), {className: 'bo-product__thumb bo-product__thumb--empty'}))">
                                @else
                                    <span class="bo-product__thumb bo-product__thumb--empty" aria-hidden="true"></span>
                                @endif
                                <span class="bo-product__body">
                                    <span class="bo-strong bo-ellipsis" title="{{ $title }}">{{ $title ? Str::limit($title, 60) : '#'.$request->source_id }}</span>
                                    @if($location)<span class="bo-dtable__sub bo-ellipsis">{{ $location }}</span>@endif
                                </span>
                                @if($front)
                                    <a href="{{ $front }}" target="_blank" rel="noopener" class="bo-product__open" title="{{ __('admin.backoffice.lists.view_on_site') }}" aria-label="{{ __('admin.backoffice.lists.view_on_site') }}">↗</a>
                                @endif
                            </div>
                        </td>
                        <td class="bo-dtable__date" data-label="{{ __('admin.backoffice.lists.col.travel') }}">
                            <span class="bo-strong">{{ $request->preferred_date?->format('d.m.Y') ?? '–' }}@if($to) – {{ $to->format('d.m.Y') }}@endif</span>
                            <span class="bo-dtable__sub">
                                {{ trans_choice('admin.backoffice.lists.persons', (int) $request->number_of_persons, ['count' => (int) $request->number_of_persons]) }}@if(! empty($request->nights)) · {{ trans_choice('admin.backoffice.lists.nights', (int) $request->nights, ['count' => (int) $request->nights]) }}@endif
                            </span>
                        </td>
                        <td class="bo-dtable__status" data-label="{{ __('admin.backoffice.lists.col.status') }}">
                            @include('admin.partials.request-status-dropdown', [
                                'item' => $request,
                                'updateUrl' => route('admin.'.$folder.'.update-status', $request),
                                'historyUrl' => route('admin.'.$folder.'.status-history', $request),
                                'summary' => $statusSummaries[$request->id] ?? null,
                            ])
                        </td>
                        <td class="bo-dtable__actions">
                            @include('admin.pages.'.$folder.'.partials.row-actions', ['request' => $request, 'offers' => $offers])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="bo-empty">{{ $filters->hasFilter() ? __('admin.backoffice.lists.no_match') : __('admin.backoffice.lists.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('backoffice.partials.list.foot', ['page' => $requests])
    </section>
</div>

@include('admin.pages.'.$folder.'.partials.index-modals')
@endsection

@section('js_after')
    @include('admin.pages.'.$folder.'.partials.index-script')
    @include('backoffice.partials.list.autosubmit')
@endsection
