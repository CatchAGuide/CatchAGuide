{{-- Phase 7: the contact message and its hand-over to a product case. --}}
<section class="bo-card bo-section" aria-labelledby="crm-panel">
    <div class="bo-section__head"><h2 id="crm-panel" class="bo-section__title">{{ __('crm.contact.heading') }}</h2></div>
    @if($panel['message'])
        <div class="bo-quote">{{ $panel['message']->description }}</div>
    @endif

    @if($panel['canHandOver'])
        <form method="POST" action="{{ route('backoffice.sales.cases.hand-over', $case) }}" class="bo-form-grid">
            @csrf
            <label class="bo-field">
                <span>{{ __('crm.handover.product') }}</span>
                <select id="crm-handover-product" name="product" class="form-select" required>
                    @foreach($panel['handOverProducts'] as $product)
                        <option value="{{ $product->value }}" @selected(old('product', $panel['assignedProduct']?->value) === $product->value)>{{ $product->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="bo-field">
                <span>{{ __('crm.handover.listing_id') }}</span>
                <input id="crm-handover-listing" type="number" min="1" name="listing_id" value="{{ old('listing_id', $case->listing_id) }}" class="form-control">
            </label>
            <label class="bo-field">
                <span>{{ __('crm.case.guests') }}</span>
                <input id="crm-handover-guests" type="number" min="1" max="99" name="guests" value="{{ old('guests') }}" class="form-control">
            </label>
            <label class="bo-field">
                <span>{{ __('crm.add.travel_from') }}</span>
                <input id="crm-handover-from" type="date" name="travel_from" value="{{ old('travel_from') }}" class="form-control">
            </label>
            <label class="bo-field">
                <span>{{ __('crm.add.travel_to') }}</span>
                <input id="crm-handover-to" type="date" name="travel_to" value="{{ old('travel_to') }}" class="form-control">
            </label>
            <p class="bo-hint bo-form-grid__full">{{ __('crm.handover.hint') }}</p>
            <div class="bo-form-grid__actions"><button class="bo-btn bo-btn--primary">{{ $panel['assignedProduct'] ? __('crm.handover.approve') : __('crm.handover.assign') }}</button></div>
        </form>
    @endif
    @include('admin.pages.crm.panels.common')
</section>
