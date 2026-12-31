{{-- Phase 7: the contact message and its hand-over to a product case. --}}
<section class="card" aria-labelledby="crm-panel">
    <div class="card-header"><h2 id="crm-panel" class="card-title mb-0">{{ __('crm.contact.heading') }}</h2></div>
    <div class="card-body">
        @if($panel['message'])
            <div class="border rounded p-2 mb-3 text-break">{!! nl2br(e($panel['message']->description)) !!}</div>
        @endif

        @if($panel['canHandOver'])
            <form method="POST" action="{{ route('backoffice.sales.cases.hand-over', $case) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1" for="crm-handover-product">{{ __('crm.handover.product') }}</label>
                    <select id="crm-handover-product" name="product" class="form-select form-select-sm" required>
                        @foreach($panel['handOverProducts'] as $product)
                            <option value="{{ $product->value }}" @selected(old('product', $panel['assignedProduct']?->value) === $product->value)>{{ $product->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="crm-handover-listing">{{ __('crm.handover.listing_id') }}</label>
                    <input id="crm-handover-listing" type="number" min="1" name="listing_id" value="{{ old('listing_id', $case->listing_id) }}" class="form-control form-control-sm">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small mb-1" for="crm-handover-guests">{{ __('crm.case.guests') }}</label>
                    <input id="crm-handover-guests" type="number" min="1" max="99" name="guests" value="{{ old('guests') }}" class="form-control form-control-sm">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small mb-1" for="crm-handover-from">{{ __('crm.add.travel_from') }}</label>
                    <input id="crm-handover-from" type="date" name="travel_from" value="{{ old('travel_from') }}" class="form-control form-control-sm">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small mb-1" for="crm-handover-to">{{ __('crm.add.travel_to') }}</label>
                    <input id="crm-handover-to" type="date" name="travel_to" value="{{ old('travel_to') }}" class="form-control form-control-sm">
                </div>
                <div class="col-12">
                    <p class="small text-muted mb-2">{{ __('crm.handover.hint') }}</p>
                    <button class="btn btn-primary btn-sm">{{ $panel['assignedProduct'] ? __('crm.handover.approve') : __('crm.handover.assign') }}</button>
                </div>
            </form>
        @endif
        @include('admin.pages.crm.panels.common')
    </div>
</section>
