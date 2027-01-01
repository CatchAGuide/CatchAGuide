@use('App\Contracts\Booking\HasStatusHistoryContract')
{{--
    Status menu + "changed by" line for an admin request list (camp/trip requests, voucher orders,
    contact requests: the CRM steps; product reports: open / in process / done).
    Needs admin.partials.booking-status-history once on the page (modal, styles and the click handler).

    @param HasStatusHistoryContract $item
    @param string $updateUrl
    @param string $historyUrl
    @param string|null $summary
--}}
@php
    $status = (string) ($item->status ?: 'open');
@endphp
<div class="dropdown">
    <button type="button"
            class="btn btn-sm dropdown-toggle js-status-dropdown-btn btn-status-{{ $status }}"
            data-bs-toggle="dropdown"
            data-bs-boundary="viewport"
            data-url="{{ $updateUrl }}"
            data-status="{{ $status }}"
            data-done-reason=""
            aria-expanded="false">
        <i class="fa js-status-btn-icon d-none" aria-hidden="true"></i><span class="js-status-btn-text">{{ $item->statusLabel() }}</span>
        <i class="fa fa-caret-down ms-1"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end request-status-menu">
        @foreach($item::statusOptions() as $value => $label)
            <li>
                <a class="dropdown-item js-status-option request-status-option {{ $status === $value ? 'active' : '' }}"
                   href="#"
                   data-status="{{ $value }}"
                   data-done-reason="">
                    <span class="request-status-dot request-status-dot--{{ $value }}" aria-hidden="true"></span>
                    <span class="request-status-option__label">{{ $label }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</div>
<button type="button"
        class="btn btn-link p-0 text-muted js-status-summary"
        data-url="{{ $historyUrl }}"
        data-bs-toggle="modal"
        data-bs-target="#statusHistoryModal"
        title="{{ __('admin.booking_status_history.button') }}">
    <i class="fa fa-stream me-1"></i><span class="js-status-summary-text">{{ $summary ?? __('admin.booking_status_history.button') }}</span>
</button>
