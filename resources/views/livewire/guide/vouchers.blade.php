{{-- Also embedded as Bookings › Vouchers (embedded: no page header). --}}
<div @class(['ga-page' => ! $embedded])>
    @unless ($embedded)
    <header class="ga-page__header">
        <div>
            <h1 class="ga-page__title">{{ __('guide_area.vouchers.title') }}</h1>
            <p class="ga-page__subtitle">{{ __('guide_area.vouchers.subtitle') }}</p>
        </div>
        <a href="{{ route('guide.area.vouchers.settings') }}" class="ga-btn ga-btn--outline">
            <i class="fas fa-cog" aria-hidden="true"></i> {{ __('guide_area.vouchers.settings_link') }}
        </a>
    </header>
    @endunless

    <div class="ga-tiles">
        @foreach ($filters as $key)
            <button type="button" class="ga-tile {{ $filter === $key ? 'is-active' : '' }}" wire:click="setFilter('{{ $key }}')"
                    aria-pressed="{{ $filter === $key ? 'true' : 'false' }}">
                <span class="ga-tile__value">{{ $counts[$key] }}</span>
                <span class="ga-tile__label">{{ __('guide_area.vouchers.filters.'.$key) }}</span>
            </button>
        @endforeach
    </div>

    <div class="ga-toolbar ga-toolbar--end">
        <label class="ga-search">
            <span class="ga-visually-hidden">{{ __('guide_area.vouchers.search') }}</span>
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" class="ga-input" wire:model.live.debounce.400ms="search" placeholder="{{ __('guide_area.vouchers.search') }}">
        </label>
    </div>

    @if ($orders->isEmpty())
        <div class="ga-empty">
            <i class="fas fa-gift" aria-hidden="true"></i>
            <p>{{ $search !== '' ? __('guide_area.vouchers.empty_search') : __('guide_area.vouchers.empty') }}</p>
        </div>
    @else
        <ul class="ga-voucher-list">
            @foreach ($orders as $order)
                @php
                    $copyLines = array_filter([
                        __('guide_area.vouchers.d_tour').': '.$order['tour_title'],
                        $order['sender_name'] ? __('guide_area.vouchers.d_from').': '.$order['sender_name'] : null,
                        $order['recipient_names'] ? __('guide_area.vouchers.recipient').': '.$order['recipient_names'] : null,
                        $order['personal_message'] ? __('guide_area.vouchers.d_message').': '.$order['personal_message'] : null,
                        __('guide_area.bookings.guests').': '.$order['number_of_guests'],
                        $order['price_label'] ? __('guide_area.vouchers.d_value').': '.$order['price_label'] : null,
                        $order['valid_until_label'] ? __('guide_area.vouchers.d_valid_until').': '.$order['valid_until_label'] : null,
                        __('guide_area.vouchers.code').': '.$order['voucher_code'],
                    ]);
                @endphp
                <li class="ga-voucher" wire:key="voucher-{{ $order['id'] }}" x-data="{ details: false, copied: false }">
                    <div class="ga-voucher__head">
                        <div class="ga-voucher__badges">
                            <span class="ga-id">{{ $order['public_id'] ?? '#'.$order['id'] }}</span>
                            @if ($order['is_cancelled'])
                                <span class="ga-status ga-status--danger">{{ __('guide_area.vouchers.cancelled_badge') }}</span>
                            @endif
                        </div>
                        <span class="ga-voucher__date">{{ $order['created_label'] }}</span>
                    </div>

                    <h2 class="ga-voucher__title">{{ $order['tour_title'] }}</h2>

                    <dl class="ga-facts">
                        <div>
                            <dt>{{ __('guide_area.bookings.guests') }}</dt>
                            <dd>{{ trans_choice('guide_area.vouchers.guests', $order['number_of_guests'], ['count' => $order['number_of_guests']]) }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('guide_area.vouchers.d_value') }}</dt>
                            <dd>{{ $order['price_label'] ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('guide_area.vouchers.d_valid_until') }}</dt>
                            <dd>{{ $order['valid_until_label'] ?? '—' }}</dd>
                        </div>
                    </dl>

                    <p class="ga-voucher__buyer">
                        <span class="ga-voucher__buyer-label">{{ __('guide_area.vouchers.buyer') }}</span>
                        <strong>{{ $order['buyer']['name'] }}</strong>
                        @if ($order['buyer']['email'])
                            · <a href="mailto:{{ $order['buyer']['email'] }}">{{ $order['buyer']['email'] }}</a>
                        @endif
                        @if ($order['buyer']['phone'])
                            · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $order['buyer']['phone']) }}">{{ $order['buyer']['phone'] }}</a>
                        @endif
                    </p>

                    <button type="button" class="ga-disclosure" @click="details = !details" :aria-expanded="details.toString()">
                        <span x-text="details ? @js(__('guide_area.bookings.hide_details')) : @js(__('guide_area.bookings.show_details'))">{{ __('guide_area.bookings.show_details') }}</span>
                        <i class="fas fa-caret-down" :class="{ 'is-open': details }" aria-hidden="true"></i>
                    </button>

                    <div class="ga-disclosure-panel" :class="{ 'is-open': details }" :aria-hidden="(!details).toString()">
                        <div class="ga-disclosure-panel__inner">
                            <div class="ga-details ga-details--voucher">
                                <div class="ga-details__col">
                                    <div class="ga-details__toolbar">
                                        <p class="ga-details__head">{{ __('guide_area.vouchers.details_title') }}</p>
                                        <button type="button" class="ga-link"
                                                @click="navigator.clipboard.writeText(@js(implode("\n", $copyLines))).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                            <i class="far fa-copy" aria-hidden="true"></i>
                                            <span x-text="copied ? @js(__('guide_area.vouchers.copied')) : @js(__('guide_area.vouchers.copy_details'))">{{ __('guide_area.vouchers.copy_details') }}</span>
                                        </button>
                                    </div>
                                    <dl>
                                        <div><dt>{{ __('guide_area.vouchers.d_from') }}</dt><dd>{{ $order['sender_name'] ?? '—' }}</dd></div>
                                        <div><dt>{{ __('guide_area.vouchers.recipient') }}</dt><dd>{{ $order['recipient_names'] ?: '—' }}</dd></div>
                                        <div><dt>{{ __('guide_area.vouchers.d_message') }}</dt><dd class="ga-voucher__message">{{ $order['personal_message'] ?? '—' }}</dd></div>
                                        <div><dt>{{ __('guide_area.vouchers.d_value') }}</dt><dd>{{ trans_choice('guide_area.vouchers.guests', $order['number_of_guests'], ['count' => $order['number_of_guests']]) }}@if ($order['price_label']) · {{ $order['price_label'] }}@endif</dd></div>
                                        <div><dt>{{ __('guide_area.vouchers.d_valid_until') }}</dt><dd>{{ $order['valid_until_label'] ?? '—' }}</dd></div>
                                        <div><dt>{{ __('guide_area.vouchers.code') }}</dt><dd><code>{{ $order['voucher_code'] }}</code></dd></div>
                                        <div><dt>{{ __('guide_area.vouchers.d_language') }}</dt><dd>{{ $order['voucher_language_label'] }}</dd></div>
                                        @if ($order['design_label'])
                                            <div><dt>{{ __('guide_area.vouchers.d_design') }}</dt><dd>{{ $order['design_label'] }}</dd></div>
                                        @endif
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if (! $order['is_cancelled'] || $order['pdf_url'])
                        <div class="ga-voucher__actions">
                            @unless ($order['is_cancelled'])
                                <label class="ga-switch">
                                    <input type="checkbox" class="ga-switch__input" role="switch" @checked($order['is_paid']) wire:click="togglePaid({{ $order['id'] }})">
                                    <span class="ga-switch__track" aria-hidden="true"></span>
                                    <span class="ga-switch__label">{{ __('guide_area.vouchers.paid') }}</span>
                                </label>
                                <label class="ga-switch">
                                    <input type="checkbox" class="ga-switch__input" role="switch" @checked($order['is_sent']) wire:click="toggleSent({{ $order['id'] }})">
                                    <span class="ga-switch__track" aria-hidden="true"></span>
                                    <span class="ga-switch__label">{{ __('guide_area.vouchers.sent') }}</span>
                                </label>
                            @endunless
                            @if ($order['pdf_url'])
                                <a href="{{ $order['pdf_url'] }}" class="ga-btn ga-btn--outline ga-btn--sm">
                                    <i class="fas fa-file-pdf" aria-hidden="true"></i> {{ __('guide_area.vouchers.pdf') }}
                                </a>
                            @endif
                            @unless ($order['is_cancelled'])
                                <button type="button"
                                        class="ga-btn ga-btn--danger-outline ga-btn--sm ga-voucher__cancel"
                                        wire:click="askCancel({{ $order['id'] }})"
                                        wire:loading.attr="disabled">
                                    <i class="far fa-times-circle" aria-hidden="true"></i> {{ __('guide_area.vouchers.cancel') }}
                                </button>
                            @endunless
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>

        {{ $orders->links('livewire.guide.partials.pager') }}
    @endif

    @include('livewire.guide.partials.voucher-cancel-modal', [
        'open' => $confirmingCancel !== null,
        'close' => 'closeCancelConfirm',
        'confirm' => 'confirmCancel',
        'titleId' => 'ga-voucher-cancel-title',
    ])
</div>
