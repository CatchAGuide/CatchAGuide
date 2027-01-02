{{-- Phase 6: the voucher order or request behind a voucher case. --}}
@use('App\Services\Sales\SalesFormat')
@php($voucher = $panel['voucher'])
<section class="bo-card bo-section" aria-labelledby="crm-panel">
    <div class="bo-section__head">
        <div class="bo-inline">
            <h2 id="crm-panel" class="bo-section__title">{{ __('crm.voucher.heading') }}</h2>
            @if($voucher)<span class="bo-muted">{{ $voucher->voucher_code }}</span>@endif
        </div>
        @if($voucher)<span class="bo-tag">{{ __('crm.process.'.$voucher->kind->value) }}</span>@endif
    </div>
    @if($voucher)
        <dl class="bo-facts">
            @if($voucher->guiding)
                <div class="bo-facts__wide"><dt>{{ __('crm.voucher.tour') }}</dt><dd class="bo-strong">#{{ $voucher->guiding->id }} · {{ $voucher->guiding->title }}</dd></div>
            @endif
            <div><dt>{{ __('crm.voucher.price') }}</dt><dd class="bo-strong">{{ SalesFormat::money($voucher->price_total, app()->getLocale()) }}</dd></div>
            <div><dt>{{ __('crm.voucher.paid') }}</dt><dd>@if($voucher->is_paid)<span class="bo-ok">✓</span> {{ __('crm.case.yes') }}@else{{ __('crm.voucher.no') }}@endif</dd></div>
            <div><dt>{{ __('crm.voucher.sent') }}</dt><dd>@if($voucher->is_sent)<span class="bo-ok">✓</span> {{ __('crm.case.yes') }}@else{{ __('crm.voucher.no') }}@endif</dd></div>
            @if($voucher->recipient_names)
                <div><dt>{{ __('crm.voucher.recipient_names') }}</dt><dd>{{ $voucher->recipient_names }}</dd></div>
            @endif
        </dl>
    @endif

    @if($panel['canConvert'])
        <details class="bo-disclosure" @if($errors->hasAny(['guiding_id', 'price', 'guests', 'recipient_names'])) open @endif>
            <summary>{{ __('crm.voucher.convert') }}</summary>
            <form method="POST" action="{{ route('backoffice.sales.cases.voucher.convert', $case) }}" class="bo-form-grid">
                @csrf
                <label class="bo-field">
                    <span>{{ __('crm.voucher.tour_id') }}</span>
                    <input id="crm-voucher-tour" type="number" min="1" name="guiding_id" value="{{ old('guiding_id', $case->listing_type === 'tour' ? $case->listing_id : null) }}" class="form-control" required>
                </label>
                <label class="bo-field">
                    <span>{{ __('crm.case.guests') }}</span>
                    <input id="crm-voucher-guests" type="number" min="1" max="99" name="guests" value="{{ old('guests', $voucher?->number_of_guests ?? $case->guests ?? 1) }}" class="form-control" required>
                </label>
                <label class="bo-field">
                    <span>{{ __('crm.voucher.price') }}</span>
                    <input id="crm-voucher-price" type="number" step="0.01" min="1" name="price" value="{{ old('price', $voucher?->price_total) }}" class="form-control" required>
                </label>
                <label class="bo-field">
                    <span>{{ __('crm.voucher.recipient_names') }}</span>
                    <input id="crm-voucher-names" type="text" name="recipient_names" maxlength="255" value="{{ old('recipient_names', $voucher?->recipient_names) }}" class="form-control">
                </label>
                <p class="bo-hint bo-form-grid__full">{{ __('crm.voucher.convert_hint') }}</p>
                <div class="bo-form-grid__actions"><button class="bo-btn bo-btn--primary">{{ __('crm.voucher.convert_button') }}</button></div>
            </form>
        </details>
    @endif
    @include('admin.pages.crm.panels.common')
</section>
