{{-- Phases 4 and 5: the request behind a camp or trip case (booking details, as in the mockup) and its offers with versions. --}}
@use('App\Services\Sales\SalesFormat')
@php
    $money = fn (?float $amount) => $amount === null ? '–' : SalesFormat::money($amount, app()->getLocale());
    $details = $panel['details'] ?? null;
    $rate = (int) round(($panel['commissionRate'] ?? 0.10) * 100);
@endphp
<section class="bo-card bo-section" aria-labelledby="crm-panel">
    <div class="bo-section__head">
        <div class="bo-inline">
            <h2 id="crm-panel" class="bo-section__title">{{ __('crm.offers.booking_details') }}</h2>
            @if($panel['record'])<span class="bo-muted">{{ __('crm.offers.request', ['id' => $panel['record']->id]) }}</span>@endif
        </div>
        @if($panel['money'])
            <span class="badge {{ $panel['money']['offer']->status->badge() }}">{{ __('crm.offers.offer_state', ['number' => $panel['money']['offer']->number, 'status' => $panel['money']['offer']->status->label()]) }}</span>
        @endif
    </div>

    @if($details)
        <dl class="bo-facts">
            <div class="bo-facts__wide">
                <dt>{{ __('crm.offers.host_'.$case->product_type->value) }}</dt>
                <dd>
                    @if($details['listingUrl'])
                        <a href="{{ $details['listingUrl'] }}" target="_blank" rel="noopener" data-bo-no-modal class="bo-strong">{{ $details['listing'] ?? '–' }} ↗</a>
                    @else
                        <span class="bo-strong">{{ $details['listing'] ?? '–' }}</span>
                    @endif
                    @if($details['location'])<span class="bo-muted"> · {{ $details['location'] }}</span>@endif
                </dd>
            </div>
            <div><dt>{{ __('crm.offers.requested_on') }}</dt><dd>{{ $details['requestedOn']?->format('d.m.Y') ?? '–' }}</dd></div>
            <div><dt>{{ __('crm.offers.arrival') }}</dt><dd>{{ $details['arrival']?->format('d.m.Y') ?? '–' }}</dd></div>
            <div><dt>{{ __('crm.offers.departure') }}</dt><dd>{{ $details['departure']?->format('d.m.Y') ?? '–' }}</dd></div>
            @if($case->product_type->value === 'camp')
                <div><dt>{{ __('crm.offers.nights') }}</dt><dd>{{ $details['nights'] ?? '–' }}</dd></div>
            @endif
            <div><dt>{{ __('crm.case.guests') }}</dt><dd>{{ $case->guests ?? '–' }}</dd></div>
            @if($details['services'] !== [])
                <div class="bo-facts__wide">
                    <dt>{{ __('crm.offers.services') }}</dt>
                    <dd class="bo-chips">
                        @foreach($details['services'] as $service)
                            <span class="bo-chip">{{ __('crm.offers.service.'.$service) }}</span>
                        @endforeach
                    </dd>
                </div>
            @endif
            @if($panel['money'])
                <div><dt>{{ __('crm.offers.total_price') }}</dt><dd class="bo-strong">{{ $money($panel['money']['total']) }}</dd></div>
                <div><dt>{{ __('crm.offers.commission', ['rate' => $rate]) }}</dt><dd class="bo-money-cag">{{ $money($panel['money']['commission']) }}</dd></div>
                <div><dt>{{ __('crm.offers.provider_share') }}</dt><dd>{{ $money($panel['money']['share']) }}</dd></div>
            @elseif($details['estimate'] !== null)
                <div><dt>{{ __('crm.offers.estimate') }}</dt><dd>{{ $money($details['estimate']) }}</dd></div>
            @endif
            @if(filled($details['wish']))
                <div class="bo-facts__wide">
                    <dt>{{ __('crm.offers.wish') }}</dt>
                    <dd><blockquote class="bo-quote">{{ $details['wish'] }}</blockquote></dd>
                </div>
            @endif
        </dl>
    @endif

    <div class="bo-section__head bo-section__head--sub">
        <h3 class="bo-section__subtitle">{{ __('crm.offers.heading') }}</h3>
        @if($panel['offers']->isNotEmpty())<span class="bo-muted">{{ trans_choice('crm.offers.versions', $panel['offers']->count(), ['count' => $panel['offers']->count()]) }}</span>@endif
    </div>

    @if($panel['offers']->isNotEmpty())
        <div class="bo-table-wrap">
            <table class="bo-table bo-table--offers">
                <thead>
                    <tr>
                        <th scope="col">{{ __('crm.offers.number') }}</th>
                        <th scope="col">{{ __('crm.offers.status') }}</th>
                        <th scope="col">{{ __('crm.offers.travel') }}</th>
                        <th scope="col" class="bo-num">{{ __('crm.offers.total') }}</th>
                        <th scope="col" class="bo-num">{{ __('crm.offers.commission', ['rate' => $rate]) }}</th>
                        <th scope="col">{{ __('crm.offers.valid_until') }}</th>
                        <th scope="col">{{ __('crm.offers.viewed') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ __('crm.offers.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($panel['offers'] as $offer)
                        @php($total = (float) $offer->total_amount)
                        <tr>
                            <td>
                                <a href="{{ route('backoffice.sales.cases.offers.edit', [$case, $offer]) }}" class="bo-strong">{{ $offer->number }}</a>
                                <span class="bo-version">v{{ $panel['versions'][$offer->id] ?? 1 }}</span>
                            </td>
                            <td><span class="badge {{ $offer->status->badge() }}">{{ $offer->status->label() }}</span></td>
                            <td class="bo-nowrap">{{ $offer->travel_from?->format('d.m.') ?? '–' }}@if($offer->travel_to) – {{ $offer->travel_to->format('d.m.Y') }}@endif</td>
                            <td class="bo-num bo-nowrap">{{ $money($total) }}</td>
                            <td class="bo-num bo-nowrap bo-money-cag">{{ $money(round($total * ($panel['commissionRate'] ?? 0.10), 2)) }}</td>
                            <td class="bo-nowrap">{{ $offer->valid_until?->format('d.m.Y') ?? '–' }}</td>
                            <td class="bo-nowrap">
                                @if($offer->viewed_at)
                                    <span class="bo-viewed" title="{{ $offer->viewed_at->format('d.m.Y H:i') }}">👁 {{ $offer->viewed_at->format('d.m. H:i') }}</span>
                                @elseif($offer->offer_sent_at)
                                    <span class="bo-muted">{{ __('crm.offers.not_viewed') }}</span>
                                @else
                                    <span class="bo-muted">–</span>
                                @endif
                            </td>
                            <td class="bo-row-actions">
                                <a href="{{ route('backoffice.sales.cases.offers.edit', [$case, $offer]) }}" class="bo-link-btn bo-link-btn--primary">{{ __('crm.offers.open') }}</a>
                                @if($offer->public_token)
                                    <a href="{{ route('sales-offers.show', ['lang' => in_array($offer->language, ['de', 'en'], true) ? $offer->language : 'de', 'token' => $offer->public_token]) }}" target="_blank" rel="noopener" data-bo-no-modal class="bo-link-btn">{{ __('crm.offers.preview') }} ↗</a>
                                @endif
                                @if($panel['canDuplicate'])
                                    <form method="POST" action="{{ route('backoffice.sales.cases.offers.duplicate', [$case, $offer]) }}" class="d-inline">
                                        @csrf
                                        <button class="bo-link-btn" title="{{ __('crm.offers.duplicate_hint') }}">{{ __('crm.offers.duplicate') }}</button>
                                    </form>
                                @endif
                            </td>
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
