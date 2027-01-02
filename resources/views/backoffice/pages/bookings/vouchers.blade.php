@extends('admin.layouts.app')

{{-- Backoffice › Bookings › Vouchers: same data and filters as the old list (VoucherOrdersController), in the CRM list layout. --}}

@section('title', __('admin.voucher_orders.title'))

@php
    $query = fn (array $change) => route('admin.voucher-orders.index', array_filter(array_merge(['kind' => $kind?->value, 'status' => $status, 'q' => $search], $change), fn ($v) => $v !== null && $v !== ''));
    $money = fn ($value, $currency = 'EUR') => number_format((float) $value, 2, ',', '.').' '.($currency === 'EUR' ? '€' : $currency);
@endphp

@section('content')
<div class="bo-page bo-dlist-page">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('admin.voucher_orders.title') }}</h1>
            <p class="bo-page__sub">{{ __('admin.voucher_orders.intro') }}</p>
        </div>
    </div>

    <div class="bo-stat-row" role="list">
        <div class="bo-stat" role="listitem"><span class="bo-stat__label">{{ __('admin.voucher_orders.total') }}</span><span class="bo-stat__value">{{ (int) $totals->orders }}</span></div>
        <div class="bo-stat" role="listitem"><span class="bo-stat__label">{{ __('admin.voucher_orders.volume') }}</span><span class="bo-stat__value">{{ $money($totals->volume) }}</span></div>
        <div class="bo-stat" role="listitem"><span class="bo-stat__label">{{ __('admin.voucher_orders.commission') }}</span><span class="bo-stat__value bo-stat__value--ok">{{ $money($totals->commission) }}</span></div>
    </div>

    <section class="bo-card bo-filters" aria-label="{{ __('admin.backoffice.lists.filter') }}">
        <nav class="bo-filters__pills" aria-label="{{ __('admin.voucher_orders.col_kind') }}">
            @foreach(['' => 'filter_all', 'order' => 'filter_orders', 'request' => 'filter_requests'] as $value => $label)
                <a href="{{ $query(['kind' => $value]) }}" @class(['bo-filter-pill', 'is-on' => ($kind?->value ?? '') === $value]) @if(($kind?->value ?? '') === $value) aria-current="page" @endif>{{ __('admin.voucher_orders.'.$label) }}</a>
            @endforeach
        </nav>
        <form method="GET" class="bo-filters__row">
            @if($kind)<input type="hidden" name="kind" value="{{ $kind->value }}">@endif
            <label class="bo-field bo-field--wide">
                <span>{{ __('admin.backoffice.lists.search') }}</span>
                <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('admin.voucher_orders.search_placeholder') }}">
            </label>
            <label class="bo-field">
                <span>{{ __('admin.voucher_orders.col_status') }}</span>
                <select name="status" class="form-select" data-bo-autosubmit>
                    <option value="">{{ __('admin.backoffice.lists.all') }}</option>
                    @foreach($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="bo-btn bo-btn--ghost">{{ __('admin.backoffice.lists.apply') }}</button>
            @if($search !== '' || $status || $kind)
                <a href="{{ route('admin.voucher-orders.index') }}" class="bo-link-btn bo-link-btn--primary">{{ __('admin.backoffice.lists.reset') }}</a>
            @endif
        </form>
    </section>

    <section class="bo-card bo-card--flush" aria-label="{{ __('admin.voucher_orders.title') }}">
        <div class="bo-dtable-wrap" id="voucher-orders-table">
            <table class="bo-dtable bo-dtable--vouchers" data-bo-table="plain" data-bo-paginate="off">
                <thead>
                    <tr>
                        <th>{{ __('admin.voucher_orders.col_code') }}</th>
                        <th>{{ __('admin.voucher_orders.col_buyer') }}</th>
                        <th>{{ __('admin.voucher_orders.col_tour') }}</th>
                        <th class="bo-num">{{ __('admin.voucher_orders.col_price') }}</th>
                        <th>{{ __('admin.voucher_orders.col_valid_until') }}</th>
                        <th>{{ __('admin.voucher_orders.col_status') }}</th>
                        <th class="bo-dtable__actions-h"><span class="visually-hidden">{{ __('admin.voucher_orders.col_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                @forelse($orders as $order)
                    @php
                        $isRequest = $order->isRequest();
                        $commissionPaid = $order->financeItem?->paid_status === 'paid';
                    @endphp
                    <tr>
                        <td class="bo-dtable__id" data-label="{{ __('admin.voucher_orders.col_code') }}">
                            <span class="bo-strong bo-mono">{{ $order->voucher_code ?: '#'.$order->id }}</span>
                            <span class="bo-mini-tag bo-mini-tag--{{ $order->kind->value }}">{{ __('admin.voucher_orders.kind_'.$order->kind->value) }}</span>
                        </td>
                        <td class="bo-dtable__who" data-label="{{ __('admin.voucher_orders.col_buyer') }}">
                            <span class="bo-strong bo-ellipsis">{{ $order->buyerName() ?: '–' }}</span>
                            @if($order->buyer_email)<a href="mailto:{{ $order->buyer_email }}" class="bo-dtable__sub bo-ellipsis">{{ $order->buyer_email }}</a>@endif
                            @if($order->buyerPhone())<span class="bo-dtable__sub">{{ $order->buyerPhone() }}</span>@endif
                            @if($order->recipient_names)<span class="bo-dtable__sub bo-ellipsis" title="{{ $order->recipient_names }}">{{ __('admin.voucher_orders.recipients', ['names' => $order->recipient_names]) }}</span>@endif
                        </td>
                        <td class="bo-dtable__what" data-label="{{ __('admin.voucher_orders.col_tour') }}">
                            @if($isRequest)
                                <span class="bo-strong">{{ __('admin.voucher_orders.request_tour') }}</span>
                                <span class="bo-dtable__sub bo-ellipsis">{{ $order->requestDestination() ?: __('admin.voucher_orders.request_open') }}</span>
                            @else
                                <a href="{{ route('admin.guidings.edit', $order->guiding_id) }}" class="bo-strong bo-ellipsis" title="{{ $order->tour_title_snapshot }}">{{ $order->tour_title_snapshot }}</a>
                                <span class="bo-dtable__sub bo-ellipsis">
                                    @if($order->guide)<a href="{{ route('admin.guides.edit', $order->guide) }}">{{ $order->guide->full_name }}</a> · @endif{{ __('admin.voucher_orders.design_'.($order->design_type?->value ?? 'cag_standard')) }}
                                </span>
                            @endif
                            @if($order->number_of_guests)<span class="bo-dtable__sub">{{ trans_choice('admin.backoffice.lists.persons', (int) $order->number_of_guests, ['count' => (int) $order->number_of_guests]) }}</span>@endif
                        </td>
                        <td class="bo-num bo-dtable__money" data-label="{{ __('admin.voucher_orders.col_price') }}">
                            <span class="bo-strong">{{ $money($order->price_total, $order->currency) }}</span>
                            @unless($isRequest)
                                <span class="bo-dtable__sub" title="{{ __('admin.voucher_orders.commission') }}">{{ __('admin.backoffice.lists.tours.cag_share', ['amount' => number_format((float) $order->commission_amount, 2, ',', '.')]) }}</span>
                                <span @class(['bo-mini-tag', 'bo-mini-tag--ok' => $commissionPaid])>{{ $commissionPaid ? __('admin.voucher_orders.paid') : __('admin.voucher_orders.unpaid') }}</span>
                            @endunless
                        </td>
                        <td class="bo-dtable__date" data-label="{{ __('admin.voucher_orders.col_valid_until') }}">
                            <span class="bo-strong">{{ $order->valid_until?->format('d.m.Y') ?? '–' }}</span>
                            <span class="bo-dtable__sub">{{ __('admin.backoffice.lists.ordered', ['date' => $order->created_at?->format('d.m.Y H:i') ?? '–']) }}</span>
                        </td>
                        <td class="bo-dtable__status" data-label="{{ __('admin.voucher_orders.col_status') }}">
                            @include('admin.partials.request-status-dropdown', [
                                'item' => $order,
                                'updateUrl' => route('admin.voucher-orders.update-status', $order),
                                'historyUrl' => route('admin.voucher-orders.status-history', $order),
                                'summary' => $statusHistory->summary($order),
                            ])
                        </td>
                        <td class="bo-dtable__actions">
                            @include('admin.pages.voucher-orders.partials.row-actions', ['order' => $order])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="bo-empty">{{ __('admin.voucher_orders.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('backoffice.partials.list.foot', ['page' => $orders])
    </section>
</div>

@include('admin.pages.voucher-orders.partials.index-modals')
@endsection

@section('js_after')
    @include('admin.pages.voucher-orders.partials.index-script')
    @include('backoffice.partials.list.autosubmit')
@endsection
