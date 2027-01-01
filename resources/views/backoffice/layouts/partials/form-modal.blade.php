{{-- Desktop form modal: create/edit pages open here instead of replacing the page (see form-modal-script). --}}
<dialog class="bo-modal" id="bo-form-modal" aria-labelledby="bo-form-modal-title">
    <div class="bo-modal__bar">
        <span class="bo-modal__title" id="bo-form-modal-title"></span>
        <a class="bo-modal__full" href="#" target="_top" data-bo-modal-full>{{ __('admin.backoffice.modal_full_page') }} ↗</a>
        <button type="button" class="bo-modal__close" data-bo-modal-close aria-label="{{ __('admin.backoffice.modal_close') }}">✕</button>
    </div>
    <div class="bo-modal__body">
        <iframe class="bo-modal__frame" name="bo-form-modal-frame" title="{{ __('admin.backoffice.modal_loading') }}"></iframe>
        <div class="bo-modal__loading" role="status"><span class="bo-modal__spinner" aria-hidden="true"></span>{{ __('admin.backoffice.modal_loading') }}</div>
    </div>
</dialog>
