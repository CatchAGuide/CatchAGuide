<div class="ga-onb__nav">
    @if($showBack ?? true)
        <button type="button" class="ga-btn ga-btn--outline wizard-prev">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('accommodations.previous') }}
        </button>
    @else
        <span></span>
    @endif
    <button type="button" class="ga-btn ga-btn--dark wizard-next">
        {{ __('accommodations.next') }} <i class="fas fa-arrow-right" aria-hidden="true"></i>
    </button>
</div>
