{{-- Two-state switch in a Booking terms card header (Trello #1024): Catch A Guide standard | My own terms. --}}
<div class="ga-modeswitch" role="radiogroup" aria-label="{{ $label }}">
    @foreach (['cag_standard' => __('guide_area.booking_terms.standard'), 'custom' => __('guide_area.booking_terms.own_terms')] as $mode => $modeLabel)
        <label @class(['ga-modeswitch__option', 'is-active' => $value === $mode])>
            <input type="radio" class="ga-visually-hidden" name="{{ $model }}" value="{{ $mode }}" wire:model.live="{{ $model }}">
            <span>{{ $modeLabel }}</span>
        </label>
    @endforeach
</div>
