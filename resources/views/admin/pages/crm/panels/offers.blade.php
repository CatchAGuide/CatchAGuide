{{-- Phases 4 and 5: the request behind a camp or trip case and its offers. --}}
<section class="bo-card bo-section" aria-labelledby="crm-panel">
    <div class="bo-section__head">
        <div class="bo-inline">
            <h2 id="crm-panel" class="bo-section__title">{{ __('crm.offers.heading') }}</h2>
            @if($panel['record'])<span class="bo-muted">{{ __('crm.offers.request', ['id' => $panel['record']->id]) }}</span>@endif
        </div>
    </div>

    @if($panel['offers']->isNotEmpty())
        <div class="bo-table-wrap">
            <table class="bo-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('crm.offers.number') }}</th>
                        <th scope="col">{{ __('crm.offers.status') }}</th>
                        <th scope="col" class="bo-num">{{ __('crm.offers.total') }}</th>
                        <th scope="col">{{ __('crm.offers.valid_until') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($panel['offers'] as $offer)
                        <tr>
                            <td><a href="{{ route('backoffice.sales.cases.offers.edit', [$case, $offer]) }}" class="bo-strong">{{ $offer->number }}</a></td>
                            <td><span class="badge {{ $offer->status->badge() }}">{{ $offer->status->label() }}</span></td>
                            <td class="bo-num">{{ number_format((float) $offer->total_amount, 2, ',', '.') }} €</td>
                            <td>{{ $offer->valid_until?->format('d.m.Y') ?? '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="bo-hint">{{ __('crm.offers.none') }}</p>
    @endif

    @if($panel['canCreateOffer'] && $panel['offers']->isEmpty())
        <form method="POST" action="{{ route('backoffice.sales.cases.offers.store', $case) }}" class="bo-form-row">
            @csrf
            @if($panel['needsListing'])
                <label class="bo-field">
                    <span>{{ __('crm.offers.listing_id_'.$case->product_type->value) }}</span>
                    <input id="crm-offer-listing" type="number" min="1" name="listing_id" value="{{ old('listing_id') }}" class="form-control" required>
                </label>
            @endif
            <button class="bo-btn bo-btn--primary">+ {{ __('crm.offers.create') }}</button>
        </form>
    @endif
    @include('admin.pages.crm.panels.common')
</section>
