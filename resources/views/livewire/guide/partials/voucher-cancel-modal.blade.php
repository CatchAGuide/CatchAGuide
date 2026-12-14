{{-- Double-confirm before marking a voucher order as not completed. --}}
@if ($open)
    <div class="ga-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="{{ $titleId }}"
         wire:keydown.escape.window="{{ $close }}">
        <div class="ga-modal__backdrop" wire:click="{{ $close }}"></div>
        <div class="ga-modal__dialog">
            <h2 class="ga-modal__title" id="{{ $titleId }}">{{ __('guide_area.vouchers.cancel_title') }}</h2>
            <p class="ga-modal__help">{{ __('guide_area.vouchers.cancel_help') }}</p>
            <div class="ga-modal__actions">
                <button type="button"
                        class="ga-btn ga-btn--outline"
                        wire:click="{{ $close }}"
                        wire:loading.attr="disabled">
                    {{ __('guide_area.vouchers.cancel_keep') }}
                </button>
                <button type="button"
                        class="ga-btn ga-btn--danger"
                        wire:click="{{ $confirm }}"
                        wire:loading.attr="disabled">
                    {{ __('guide_area.vouchers.cancel_submit') }}
                </button>
            </div>
        </div>
    </div>
@endif
