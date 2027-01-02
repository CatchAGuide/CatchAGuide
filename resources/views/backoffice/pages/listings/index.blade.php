@use('Illuminate\Support\Carbon')
@extends('admin.layouts.app')

{{-- Backoffice › Listings › All listings: guidings, accommodations, camps and trips in one list, paged on the server. --}}

@section('title', __('admin.backoffice.lists.listings.title'))

@php
    $t = 'admin.backoffice.lists.listings.';
    $pills = [['key' => null, 'label' => __('admin.backoffice.lists.all'), 'count' => array_sum($typeCounts)]];
    foreach ($typeOptions as $key => $label) {
        $pills[] = ['key' => $key, 'label' => __($t.'type.'.$key), 'count' => (int) ($typeCounts[$key] ?? 0)];
    }
    $price = function (array $row): string {
        if ($row['price_low'] === null) {
            return '–';
        }
        $from = number_format((float) $row['price_low'], 0, ',', '.');
        $to = $row['price_high'] !== null ? number_format((float) $row['price_high'], 0, ',', '.') : null;
        $to = $to === $from ? null : $to;
        $symbol = ($row['currency'] ?? 'EUR') === 'EUR' ? '€' : $row['currency'];

        return $to ? $from.'–'.$to.' '.$symbol : __('admin.backoffice.lists.listings.from', ['price' => $from.' '.$symbol]);
    };
@endphp

@section('content')
<div class="bo-page bo-dlist-page">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __($t.'title') }}</h1>
            <p class="bo-page__sub">{{ __($t.'subheading') }}</p>
        </div>
        <a href="{{ route('admin.listings.consolidated.export', array_filter(['types' => $type, 'status' => $filters->status, 'q' => $filters->q, 'has_bookings' => $filters->get('bookings')], fn ($v) => $v !== null && $v !== '')) }}" class="bo-btn bo-btn--ghost bo-btn--lg" data-bo-no-modal>{{ __($t.'export') }}</a>
    </div>

    @include('backoffice.partials.list.filters', [
        'filters' => $filters,
        'pills' => $pills,
        'pillParam' => 'type',
        'placeholder' => __($t.'search_placeholder'),
        'selects' => [
            'status' => ['label' => __('admin.backoffice.lists.col.status'), 'all' => __('admin.backoffice.lists.all'), 'value' => $filters->status, 'options' => collect($statusOptions)->map(fn ($label, $key) => __($t.'status.'.$key))->all()],
            'bookings' => ['label' => __($t.'bookings'), 'all' => __('admin.backoffice.lists.all'), 'options' => ['1' => __($t.'with_bookings'), '0' => __($t.'without_bookings')]],
        ],
    ])

    <section class="bo-card bo-card--flush" aria-label="{{ __($t.'title') }}">
        <div class="bo-dtable-wrap">
            <table class="bo-dtable bo-dtable--listings" data-bo-table="plain" data-bo-paginate="off">
                <thead>
                    <tr>
                        <th>{{ __($t.'col_listing') }}</th>
                        <th>{{ __($t.'col_owner') }}</th>
                        <th class="bo-num">{{ __($t.'col_price') }}</th>
                        <th class="bo-num">{{ __($t.'bookings') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.status') }}</th>
                        <th class="bo-dtable__actions-h"><span class="visually-hidden">{{ __('admin.backoffice.lists.col.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td class="bo-dtable__what" data-label="{{ __($t.'col_listing') }}">
                            <a href="{{ $row['admin_edit_url'] }}" class="bo-strong bo-ellipsis bo-ellipsis--wide" title="{{ $row['title'] }}">{{ $row['title'] ?: '#'.$row['id'] }}</a>
                            <span class="bo-dtable__sub bo-ellipsis bo-ellipsis--wide">
                                <span class="bo-tag bo-tag--{{ $row['type'] === 'guiding' ? 'tour' : ($row['type'] === 'accommodation' ? 'contact' : $row['type']) }}">{{ __($t.'type_one.'.$row['type']) }}</span>
                                #{{ $row['id'] }}@if($row['location']) · {{ $row['location'] }}@endif
                            </span>
                            <span class="bo-dtable__facts">
                                @foreach($row['meta'] as $fact)
                                    @continue($fact['icon'] === 'fa-calendar-check')
                                    <span title="{{ $fact['tooltip'] }}"><i class="fa {{ $fact['icon'] }}" aria-hidden="true"></i> {{ $fact['text'] }}</span>
                                @endforeach
                            </span>
                        </td>
                        <td class="bo-dtable__who" data-label="{{ __($t.'col_owner') }}">
                            @if($row['owner_name'])
                                <div class="bo-person">
                                    @include('backoffice.partials.avatar', ['name' => $row['owner_name']])
                                    <span class="bo-person__body">
                                        <span class="bo-strong bo-ellipsis">{{ $row['owner_name'] }}</span>
                                        @if($row['owner_email'])<a href="mailto:{{ $row['owner_email'] }}" class="bo-dtable__sub bo-ellipsis">{{ $row['owner_email'] }}</a>@endif
                                    </span>
                                </div>
                            @else
                                <span class="bo-muted">–</span>
                            @endif
                        </td>
                        <td class="bo-num bo-dtable__money" data-label="{{ __($t.'col_price') }}"><span class="bo-strong">{{ $price($row) }}</span></td>
                        <td class="bo-num" data-label="{{ __($t.'bookings') }}">{{ (int) $row['bookings_count'] }}</td>
                        <td class="bo-dtable__status" data-label="{{ __('admin.backoffice.lists.col.status') }}">
                            <span class="bo-mini-tag bo-mini-tag--{{ $row['status'] ?: 'inactive' }}">{{ $row['status'] ? __($t.'status.'.$row['status']) : '–' }}</span>
                            <span class="bo-dtable__sub">{{ __($t.'created', ['date' => $row['created_at'] ? Carbon::parse($row['created_at'])->format('d.m.Y') : '–']) }}</span>
                        </td>
                        <td class="bo-dtable__actions">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ $row['admin_edit_url'] }}" class="btn btn-outline-secondary" title="{{ __($t.'edit') }}" aria-label="{{ __($t.'edit') }}"><i class="fa fa-pen"></i></a>
                                @if($row['public_url'])
                                    <a href="{{ $row['public_url'] }}" target="_blank" rel="noopener" data-bo-no-modal class="btn btn-outline-secondary" title="{{ __($t.'view') }}" aria-label="{{ __($t.'view') }}"><i class="fa fa-external-link-alt"></i></a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="bo-empty">{{ $filters->hasFilter() ? __('admin.backoffice.lists.no_match') : __('admin.backoffice.lists.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('backoffice.partials.list.foot', ['page' => $rows])
    </section>
</div>
@endsection

@push('js_after')
    @include('backoffice.partials.list.autosubmit')
@endpush
