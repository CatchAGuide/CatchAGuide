{{-- Modals of the voucher orders list, shared by the old list and the backoffice list. --}}
<div class="modal fade" id="voucherCommentModal" tabindex="-1" aria-labelledby="voucherCommentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="voucherCommentModalLabel">{{ __('admin.voucher_orders.comment') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('admin.voucher_orders.comment_close') }}"></button>
            </div>
            <div class="modal-body">
                <label for="voucher-comment-text" class="form-label">{{ __('admin.voucher_orders.comment_label') }}</label>
                <textarea class="form-control" id="voucher-comment-text" rows="6" placeholder="{{ __('admin.voucher_orders.comment_placeholder') }}"></textarea>
                <p class="form-text text-muted small mb-0">{{ __('admin.voucher_orders.comment_hint') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('admin.voucher_orders.comment_close') }}</button>
                <button type="button" class="btn btn-primary" id="voucher-comment-save">{{ __('admin.voucher_orders.comment_save') }}</button>
            </div>
        </div>
    </div>
</div>
@include('admin.partials.booking-status-history')
