{{-- Row actions of a voucher order: used by the old list and the backoffice list. $order --}}
@php($isRequest = $order->isRequest())
@unless($isRequest)
    @include('admin.partials.booking-link-buttons', ['type' => 'voucher', 'id' => $order->id, 'email' => $order->buyer_email, 'part' => 'form'])
@endunless
<div class="btn-group btn-group-sm">
    <button type="button"
            class="btn {{ $order->admin_comment ? 'btn-warning' : 'btn-outline-secondary' }} js-voucher-comment"
            data-url="{{ route('admin.voucher-orders.comment.show', $order) }}"
            title="{{ __('admin.voucher_orders.comment') }}"
            aria-label="{{ __('admin.voucher_orders.comment') }}">
        <i class="fa fa-sticky-note"></i>
    </button>
    @if($order->personal_message)
        <button type="button"
                class="btn btn-outline-info"
                data-bs-toggle="popover"
                data-bs-trigger="focus"
                data-bs-placement="left"
                data-bs-content="{{ $order->personal_message }}"
                title="{{ __('admin.voucher_orders.view_message') }}"
                aria-label="{{ __('admin.voucher_orders.view_message') }}">
            <i class="fa fa-comment"></i>
        </button>
    @endif
    @unless($isRequest)
        @include('admin.partials.booking-link-buttons', ['type' => 'voucher', 'id' => $order->id, 'email' => $order->buyer_email])
    @endunless
    @if($order->design_type?->generatesPdf())
        <a href="{{ route('admin.voucher-orders.pdf', $order) }}"
           class="btn btn-outline-primary"
           title="{{ __('admin.voucher_orders.download_pdf') }}"
           aria-label="{{ __('admin.voucher_orders.download_pdf') }}">
            <i class="fa fa-file-pdf"></i>
        </a>
    @endif
</div>
