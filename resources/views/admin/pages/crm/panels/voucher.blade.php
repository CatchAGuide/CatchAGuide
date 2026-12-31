{{-- Phase 6: the voucher order or request behind a voucher case. --}}
<section class="card" aria-labelledby="crm-panel">
    <div class="card-header"><h2 id="crm-panel" class="card-title mb-0">{{ __('crm.voucher.heading') }}</h2></div>
    <div class="card-body">
        @php($voucher = $panel['voucher'])
        @if($voucher)
            <dl class="row mb-3">
                <dt class="col-sm-4">{{ __('crm.voucher.code') }}</dt><dd class="col-sm-8">{{ $voucher->voucher_code }} · {{ __('crm.process.'.$voucher->kind->value) }}</dd>
                @if($voucher->guiding)
                    <dt class="col-sm-4">{{ __('crm.voucher.tour') }}</dt><dd class="col-sm-8">#{{ $voucher->guiding->id }} · {{ $voucher->guiding->title }}</dd>
                @endif
                <dt class="col-sm-4">{{ __('crm.voucher.price') }}</dt><dd class="col-sm-8">{{ number_format((float) $voucher->price_total, 2, ',', '.') }} €</dd>
                <dt class="col-sm-4">{{ __('crm.voucher.paid') }}</dt><dd class="col-sm-8">{{ $voucher->is_paid ? __('crm.case.yes') : __('crm.voucher.no') }}</dd>
                <dt class="col-sm-4">{{ __('crm.voucher.sent') }}</dt><dd class="col-sm-8">{{ $voucher->is_sent ? __('crm.case.yes') : __('crm.voucher.no') }}</dd>
                @if($voucher->recipient_names)
                    <dt class="col-sm-4">{{ __('crm.voucher.recipient_names') }}</dt><dd class="col-sm-8">{{ $voucher->recipient_names }}</dd>
                @endif
            </dl>
        @endif

        @if($panel['canConvert'])
            <details @if($errors->hasAny(['guiding_id', 'price'])) open @endif>
                <summary class="mb-2">{{ __('crm.voucher.convert') }}</summary>
                <form method="POST" action="{{ route('backoffice.sales.cases.voucher.convert', $case) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="crm-voucher-tour">{{ __('crm.voucher.tour_id') }}</label>
                        <input id="crm-voucher-tour" type="number" min="1" name="guiding_id" value="{{ old('guiding_id', $case->listing_type === 'tour' ? $case->listing_id : null) }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1" for="crm-voucher-guests">{{ __('crm.case.guests') }}</label>
                        <input id="crm-voucher-guests" type="number" min="1" max="99" name="guests" value="{{ old('guests', $voucher?->number_of_guests ?? $case->guests ?? 1) }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="crm-voucher-price">{{ __('crm.voucher.price') }}</label>
                        <input id="crm-voucher-price" type="number" step="0.01" min="1" name="price" value="{{ old('price', $voucher?->price_total) }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small mb-1" for="crm-voucher-names">{{ __('crm.voucher.recipient_names') }}</label>
                        <input id="crm-voucher-names" type="text" name="recipient_names" maxlength="255" value="{{ old('recipient_names', $voucher?->recipient_names) }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <p class="small text-muted mb-2">{{ __('crm.voucher.convert_hint') }}</p>
                        <button class="btn btn-primary btn-sm">{{ __('crm.voucher.convert_button') }}</button>
                    </div>
                </form>
            </details>
        @endif
        @include('admin.pages.crm.panels.common')
    </div>
</section>
