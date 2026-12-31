{{-- Phases 4 and 5: the request behind a camp or trip case and its offers. --}}
<section class="card" aria-labelledby="crm-panel">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 id="crm-panel" class="card-title mb-0">{{ __('crm.offers.heading') }}</h2>
    </div>
    <div class="card-body">
        @if($panel['record'])
            <p class="small text-muted">{{ __('crm.offers.request', ['id' => $panel['record']->id]) }}</p>
        @endif

        @if($panel['offers']->isNotEmpty())
            <div class="table-responsive mb-3">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('crm.offers.number') }}</th>
                            <th scope="col">{{ __('crm.offers.status') }}</th>
                            <th scope="col" class="text-end">{{ __('crm.offers.total') }}</th>
                            <th scope="col">{{ __('crm.offers.valid_until') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($panel['offers'] as $offer)
                            <tr>
                                <td><a href="{{ route('backoffice.sales.cases.offers.edit', [$case, $offer]) }}">{{ $offer->number }}</a></td>
                                <td><span class="badge {{ $offer->status->badge() }}">{{ $offer->status->label() }}</span></td>
                                <td class="text-end">{{ number_format((float) $offer->total_amount, 2, ',', '.') }} €</td>
                                <td>{{ $offer->valid_until?->format('d.m.Y') ?? '–' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-muted">{{ __('crm.offers.none') }}</p>
        @endif

        @if($panel['canCreateOffer'] && $panel['offers']->isEmpty())
            <form method="POST" action="{{ route('backoffice.sales.cases.offers.store', $case) }}" class="d-flex flex-wrap align-items-end gap-2">
                @csrf
                @if($panel['needsListing'])
                    <div>
                        <label class="form-label small mb-1" for="crm-offer-listing">{{ __('crm.offers.listing_id_'.$case->product_type->value) }}</label>
                        <input id="crm-offer-listing" type="number" min="1" name="listing_id" value="{{ old('listing_id') }}" class="form-control form-control-sm" required>
                    </div>
                @endif
                <button class="btn btn-primary btn-sm"><i class="fe fe-file-plus me-1"></i>{{ __('crm.offers.create') }}</button>
            </form>
        @endif
        @include('admin.pages.crm.panels.common')
    </div>
</section>
