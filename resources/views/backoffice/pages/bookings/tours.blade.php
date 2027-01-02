@use('Carbon\Carbon')
@extends('admin.layouts.app')

{{-- Backoffice › Bookings › Tours: server-side filters and paging. Row actions, modals and scripts are shared with the old list. --}}

@section('title', __('admin.backoffice.lists.tours.title'))

@section('content')
@php
    $pills = [['key' => null, 'label' => __('admin.backoffice.lists.all'), 'count' => array_sum($statusCounts)]];
    foreach ($statuses as $status) {
        $pills[] = ['key' => $status, 'label' => __('admin.backoffice.lists.tours.status.'.$status), 'count' => (int) ($statusCounts[$status] ?? 0)];
    }
@endphp
<div class="bo-page bo-dlist-page">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('admin.backoffice.lists.tours.title') }}</h1>
            <p class="bo-page__sub">{{ __('admin.backoffice.lists.tours.subheading') }}</p>
        </div>
        <button type="button" class="bo-btn bo-btn--primary bo-btn--lg" data-bs-toggle="modal" data-bs-target="#manualBookingModal">+ {{ __('admin.backoffice.lists.tours.create') }}</button>
    </div>

    @include('backoffice.partials.list.filters', [
        'filters' => $filters,
        'pills' => $pills,
        'placeholder' => __('admin.backoffice.lists.tours.search_placeholder'),
        'selects' => [
            'checkout' => ['label' => __('admin.backoffice.lists.tours.checkout'), 'all' => __('admin.backoffice.lists.all'), 'options' => [
                'guest' => __('admin.backoffice.lists.tours.guest'), 'account' => __('admin.backoffice.lists.tours.account'),
            ]],
            'billing' => ['label' => __('admin.backoffice.lists.tours.billing'), 'all' => __('admin.backoffice.lists.all'), 'options' => [
                'to_bill' => __('admin.backoffice.lists.tours.to_bill'), 'billed' => __('admin.backoffice.lists.tours.billed'),
            ]],
        ],
    ])

    <section class="bo-card bo-card--flush" aria-label="{{ __('admin.backoffice.lists.tours.title') }}">
        <div class="bo-dtable-wrap">
            <table class="bo-dtable bo-dtable--tours" data-bo-table="plain" data-bo-paginate="off">
                <thead>
                    <tr>
                        <th>{{ __('admin.backoffice.lists.col.booking') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.customer') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.tour') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.date') }}</th>
                        <th class="bo-num">{{ __('admin.backoffice.lists.col.amount') }}</th>
                        <th>{{ __('admin.backoffice.lists.col.status') }}</th>
                        <th class="bo-dtable__actions-h"><span class="visually-hidden">{{ __('admin.backoffice.lists.col.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse($bookings as $booking)
                    @php
                        $status = strtolower((string) $booking->status) ?: 'pending';
                        $customer = $booking->user ? trim(($booking->user->firstname ?? '').' '.($booking->user->lastname ?? '')) : '';
                        $email = $booking->email ?: $booking->user?->email;
                        $over = $status === 'accepted' && $booking->isBookingOver();
                    @endphp
                    <tr>
                        <td class="bo-dtable__id" data-label="{{ __('admin.backoffice.lists.col.booking') }}">
                            <span class="bo-strong">{{ $booking->booking_number ?: '#'.$booking->id }}</span>
                            <span @class(['bo-mini-tag', 'bo-mini-tag--guest' => $booking->is_guest])>{{ $booking->is_guest ? __('admin.backoffice.lists.tours.guest') : __('admin.backoffice.lists.tours.account') }}</span>
                        </td>
                        <td class="bo-dtable__who" data-label="{{ __('admin.backoffice.lists.col.customer') }}">
                            <span class="bo-strong bo-ellipsis">{{ $customer ?: __('admin.backoffice.lists.tours.guest') }}</span>
                            @if($email)<a href="mailto:{{ $email }}" class="bo-dtable__sub bo-ellipsis">{{ $email }}</a>@endif
                            @if($booking->phone)<span class="bo-dtable__sub">{{ str_starts_with(trim($booking->phone), '+') ? trim($booking->phone) : trim(($booking->phone_country_code ?? '').' '.$booking->phone) }}</span>@endif
                        </td>
                        <td class="bo-dtable__what" data-label="{{ __('admin.backoffice.lists.col.tour') }}">
                            @if($booking->guiding)
                                <a href="{{ route('admin.guidings.edit', $booking->guiding->id) }}" class="bo-strong bo-ellipsis" title="{{ $booking->guiding->title }}">{{ $booking->guiding->title }}</a>
                                <span class="bo-dtable__sub bo-ellipsis">
                                    @if($booking->guiding->user)<a href="{{ route('admin.guides.edit', $booking->guiding->user->id) }}">{{ $booking->guiding->user->full_name }}</a>@endif
                                    @if($booking->guiding->location) · {{ $booking->guiding->location }}@endif
                                </span>
                            @else
                                <span class="bo-muted">–</span>
                            @endif
                        </td>
                        <td class="bo-dtable__date" data-label="{{ __('admin.backoffice.lists.col.date') }}">
                            <span class="bo-strong">{{ $booking->book_date ? Carbon::parse($booking->book_date)->format('d.m.Y') : '–' }}</span>
                            <span class="bo-dtable__sub">{{ __('admin.backoffice.lists.requested', ['date' => $booking->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? '–']) }}</span>
                        </td>
                        <td class="bo-num bo-dtable__money" data-label="{{ __('admin.backoffice.lists.col.amount') }}">
                            <span class="bo-strong">{{ two($booking->getGrossAmount()) }} €</span>
                            <span class="bo-dtable__sub">{{ __('admin.backoffice.lists.tours.guide_share', ['amount' => two($booking->getGuideShareAmount())]) }}</span>
                            <span class="bo-dtable__sub">{{ __('admin.backoffice.lists.tours.cag_share', ['amount' => two($booking->cag_percent)]) }}</span>
                        </td>
                        <td class="bo-dtable__status" data-label="{{ __('admin.backoffice.lists.col.status') }}">
                            <span class="bo-state bo-state--{{ $status }}">{{ __('admin.backoffice.lists.tours.status.'.$status) }}</span>
                            @if($over)
                                <span class="bo-dtable__sub">{{ $booking->is_guide_billed ? __('admin.backoffice.lists.tours.billed') : __('admin.backoffice.lists.tours.to_bill') }}</span>
                            @endif
                            <button type="button" class="bo-dtable__history js-status-summary" data-url="{{ route('admin.bookings.status-history', $booking) }}" data-bs-toggle="modal" data-bs-target="#statusHistoryModal">
                                <span class="js-status-summary-text">{{ $statusSummaries[$booking->id] ?? ($booking->employee ? __('admin.backoffice.lists.by', ['name' => $booking->employee->name]) : __('admin.booking_status_history.button')) }}</span>
                            </button>
                        </td>
                        <td class="bo-dtable__actions">
                            @include('admin.pages.bookings.partials.row-actions', ['booking' => $booking])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="bo-empty">{{ $filters->hasFilter() ? __('admin.backoffice.lists.no_match') : __('admin.backoffice.lists.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('backoffice.partials.list.foot', ['page' => $bookings])
    </section>
</div>

@include('admin.pages.bookings.partials.index-tools')
@endsection

@push('js_after')
    @include('backoffice.partials.list.autosubmit')
@endpush
