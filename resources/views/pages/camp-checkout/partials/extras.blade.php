{{-- Accommodation + optional extras. Options are rendered by Alpine so their prices follow the party size. --}}
@php
    $icon = 'pages.modern-checkout.partials.icon';
    // key => [options list, label, "none" label, Alpine label formatter]
    $selects = array_filter([
        'boat' => $pricing->boats() !== [] ? ['boats', 'checkout.camp.boat', 'checkout.camp.no_boat', 'boatLabel'] : null,
        'tour' => $pricing->tours() !== [] ? ['tours', 'checkout.camp.tour', 'checkout.camp.no_tour', 'tourLabel'] : null,
        'special' => $pricing->specials() !== [] ? ['specials', 'checkout.camp.special', 'checkout.camp.no_special', 'specialLabel'] : null,
    ]);
@endphp

@if ($pricing->hasAccommodations() || $selects !== [])
<section class="cc-section" aria-labelledby="cc-extras-title">
    <h2 class="cc-section__title" id="cc-extras-title">{{ __('checkout.camp.extras_title') }}</h2>

    @if ($pricing->hasAccommodations())
        <div class="cc-field" x-ref="field_accommodation">
            <label class="cc-field__label" for="cc-accommodation">{{ __('checkout.camp.accommodation') }}</label>
            <div class="cc-select is-active" :class="{ 'is-invalid': errors.accommodation }">
                <select
                    id="cc-accommodation"
                    class="cc-select__input"
                    name="accommodation_id"
                    x-model="accommodationId"
                    @change="onAccommodationChange()"
                    aria-describedby="cc-accommodation-error"
                >
                    <template x-for="unit in options.accommodations" :key="unit.id">
                        <option :value="String(unit.id)" :selected="String(unit.id) === accommodationId" x-text="unitLabel(unit)"></option>
                    </template>
                </select>
                @include($icon, ['name' => 'chevron-down', 'size' => 18, 'stroke' => 2, 'class' => 'cc-select__chevron'])
            </div>
            <p class="cc-field__error" id="cc-accommodation-error" x-show="errors.accommodation" x-text="errors.accommodation" x-cloak></p>
            <div class="cc-warning" role="status" x-show="overCapacity" x-cloak>
                @include($icon, ['name' => 'info', 'size' => 18, 'stroke' => 2])
                <span x-text="overCapacityLabel"></span>
            </div>
        </div>
    @endif

    @foreach ($selects as $key => [$list, $label, $none, $formatter])
        <div class="cc-field" x-ref="field_{{ $key }}">
            <label class="cc-field__label" for="cc-{{ $key }}">{{ __($label) }}</label>
            <div class="cc-select" :class="{ 'is-active': {{ $key }}Id !== '', 'is-invalid': errors.{{ $key }} }">
                <select
                    id="cc-{{ $key }}"
                    class="cc-select__input"
                    x-model="{{ $key }}Id"
                    @change="{{ $key === 'tour' ? 'onTourChange()' : ($key === 'boat' ? 'onBoatChange()' : 'clearError(\''.$key.'\')') }}"
                >
                    <option value="">{{ __($none) }}</option>
                    <template x-for="option in options.{{ $list }}" :key="option.id">
                        <option :value="String(option.id)" :selected="String(option.id) === {{ $key }}Id" x-text="{{ $formatter }}(option)"></option>
                    </template>
                </select>
                @include($icon, ['name' => 'chevron-down', 'size' => 18, 'stroke' => 2, 'class' => 'cc-select__chevron'])
            </div>
            <p class="cc-field__error" x-show="errors.{{ $key }}" x-text="errors.{{ $key }}" x-cloak></p>

            @if ($key === 'boat')
                <div class="cc-warning" role="status" x-show="boatOverCapacity" x-cloak>
                    @include($icon, ['name' => 'info', 'size' => 18, 'stroke' => 2])
                    <span x-text="boatOverCapacityLabel"></span>
                </div>
            @endif
        </div>

        @if ($key === 'boat')
            <div class="cc-field cc-field--nested" x-show="boatId !== ''" x-cloak x-ref="field_boatDays">
                <span class="cc-field__label" id="cc-boat-days-label">{{ __('checkout.camp.boat_day') }}</span>
                <div
                    class="cc-chips"
                    role="group"
                    aria-labelledby="cc-boat-days-label"
                    :class="{ 'is-invalid': errors.boatDays }"
                >
                    <template x-for="day in boatDayOptions" :key="'boat-' + day.value">
                        <button
                            type="button"
                            class="cc-chip"
                            :class="{ 'is-active': isBoatDaySelected(day.value), 'is-disabled': isTourDaySelected(day.value) }"
                            :aria-pressed="isBoatDaySelected(day.value).toString()"
                            :disabled="isTourDaySelected(day.value)"
                            @click="toggleBoatDay(day.value)"
                            x-text="day.label"
                        ></button>
                    </template>
                </div>
                <p class="cc-hint">{{ __('checkout.camp.boat_days_hint') }}</p>
                <p class="cc-field__error" x-show="errors.boatDays" x-text="errors.boatDays" x-cloak></p>
            </div>
        @endif

        @if ($key === 'tour')
            <div class="cc-field cc-field--nested" x-show="tourId !== ''" x-cloak x-ref="field_tourDays">
                <span class="cc-field__label" id="cc-tour-days-label">{{ __('checkout.camp.tour_day') }}</span>
                <div
                    class="cc-chips"
                    role="group"
                    aria-labelledby="cc-tour-days-label"
                    :class="{ 'is-invalid': errors.tourDays }"
                >
                    <template x-for="day in tourDayOptions" :key="'tour-' + day.value">
                        <button
                            type="button"
                            class="cc-chip"
                            :class="{ 'is-active': isTourDaySelected(day.value), 'is-disabled': isBoatDaySelected(day.value) }"
                            :aria-pressed="isTourDaySelected(day.value).toString()"
                            :disabled="isBoatDaySelected(day.value)"
                            @click="toggleTourDay(day.value)"
                            x-text="day.label"
                        ></button>
                    </template>
                </div>
                <p class="cc-hint">{{ __('checkout.camp.tour_days_hint') }}</p>
                <p class="cc-field__error" x-show="errors.tourDays" x-text="errors.tourDays" x-cloak></p>
            </div>
        @endif
    @endforeach
</section>
@endif
