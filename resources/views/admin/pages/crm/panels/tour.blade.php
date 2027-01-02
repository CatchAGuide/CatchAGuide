{{-- Phase 3: the booking behind a tour case (mockup: pending box, then "Booking details"). --}}
@use('App\Services\Sales\SalesFormat')
@php($booking = $panel['booking'])
@if($booking && ($panel['canAccept'] || $panel['declineUrl'] || $panel['expiresAt']))
    <section class="bo-card bo-pending {{ $panel['runningOut'] ? 'bo-pending--urgent' : '' }}" aria-labelledby="crm-pending">
        <div>
            <h2 id="crm-pending" class="bo-pending__title">{{ $panel['canAccept'] ? __('crm.tour.pending_title') : $panel['statusLabel'] }}</h2>
            @if($panel['expiresAt'])
                <div class="bo-pending__deadline">{{ __('crm.tour.deadline', ['date' => $panel['expiresAt']->format('d.m.Y H:i')]) }}</div>
            @endif
        </div>
        @if($panel['canAccept'] || $panel['declineUrl'])
            <div class="bo-inline">
                @if($panel['canAccept'])
                    <form method="POST" action="{{ route('backoffice.sales.cases.tour.accept', $case) }}">
                        @csrf
                        <button class="bo-btn bo-btn--success">✓ {{ __('crm.tour.accept_for_guide') }}</button>
                    </form>
                @endif
                @if($panel['declineUrl'])
                    <a href="{{ $panel['declineUrl'] }}" target="_blank" rel="noopener" class="bo-btn bo-btn--danger-outline">✕ {{ __('crm.tour.decline_for_guide') }}</a>
                @endif
            </div>
        @endif
    </section>
@endif

<section class="bo-card bo-section" aria-labelledby="crm-panel">
    <div class="bo-section__head">
        <div class="bo-inline">
            <h2 id="crm-panel" class="bo-section__title">{{ __('crm.tour.heading') }}</h2>
            @if($booking)<span class="bo-muted">#{{ $booking->id }} · {{ $booking->booking_number ?? '–' }}</span>@endif
        </div>
        @if($booking)<span class="bo-tag">{{ $panel['statusLabel'] }}</span>@endif
    </div>
    @if(! $booking)
        <p class="bo-hint">{{ __('crm.tour.no_booking') }}</p>
    @else
        @php($guideName = trim(($panel['guide']?->firstname ?? '').' '.($panel['guide']?->lastname ?? '')))
        <dl class="bo-facts">
            <div>
                <dt>{{ __('crm.tour.guide') }}</dt>
                <dd class="bo-strong">{{ $guideName ?: '–' }}</dd>
                @if($panel['guide']?->email)<dd><a href="mailto:{{ $panel['guide']->email }}">{{ $panel['guide']->email }}</a></dd>@endif
                @if($panel['guide']?->phone)<dd class="bo-muted">{{ $panel['guide']->phone }}</dd>@endif
            </div>
            <div><dt>{{ __('crm.tour.date') }}</dt><dd class="bo-strong">{{ $panel['bookingDate']?->format('d.m.Y') ?? '–' }}</dd></div>
            <div><dt>{{ __('crm.case.guests') }}</dt><dd class="bo-strong">{{ $booking->count_of_users }}</dd></div>
            <div><dt>{{ __('crm.tour.price') }}</dt><dd class="bo-strong">{{ SalesFormat::money($booking->price, app()->getLocale()) }}</dd></div>
            @if($booking->additional_information)
                <div class="bo-facts__wide"><dt>{{ __('crm.tour.message') }}</dt><dd><div class="bo-quote">{{ $booking->additional_information }}</div></dd></div>
            @endif
        </dl>

        @php($breakdown = $panel['breakdown'])
        @php($money = fn (float $amount) => SalesFormat::money($amount, app()->getLocale()))
        <div class="bo-breakdown">
            <h3 class="bo-breakdown__title">{{ __('crm.tour.breakdown.heading') }}</h3>
            <div class="bo-table-wrap">
                <table class="bo-table bo-table--breakdown">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('crm.tour.breakdown.position') }}</th>
                            <th scope="col" class="bo-num">{{ __('crm.tour.breakdown.price') }}</th>
                            <th scope="col" class="bo-num">{{ __('crm.tour.breakdown.commission') }}@if($breakdown['rate'] !== null) ({{ str_replace('.', app()->getLocale() === 'de' ? ',' : '.', (string) round($breakdown['rate'], 1)) }} %)@endif</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($breakdown['lines'] as $line)
                            <tr>
                                <td><span class="bo-strong">{{ __('crm.tour.breakdown.'.$line['kind']) }}</span>@if($line['label'] !== '') · {{ $line['label'] }}@endif</td>
                                <td class="bo-num">{{ $money($line['price']) }}</td>
                                <td class="bo-num bo-breakdown__cag">{{ $money($line['commission']) }}</td>
                            </tr>
                        @endforeach
                        @if(count($breakdown['lines']) === 1)
                            <tr><td colspan="3" class="bo-muted">{{ __('crm.tour.breakdown.no_extras') }}</td></tr>
                        @endif
                    </tbody>
                    <tfoot>
                        <tr class="bo-breakdown__total">
                            <th scope="row">{{ __('crm.tour.breakdown.total') }}</th>
                            <td class="bo-num">{{ $money($breakdown['total']) }}</td>
                            <td class="bo-num bo-breakdown__cag">{{ $money($breakdown['commission']) }}</td>
                        </tr>
                        <tr class="bo-breakdown__share">
                            <th scope="row">{{ __('crm.tour.breakdown.guide_share') }}</th>
                            <td></td>
                            <td class="bo-num">{{ $money($breakdown['guide']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        @if($panel['canEdit'])
            <details class="bo-disclosure" @if($errors->hasAny(['guests', 'price', 'date'])) open @endif>
                <summary>{{ __('crm.tour.edit.heading') }}</summary>
                <form method="POST" action="{{ route('backoffice.sales.cases.tour.update', $case) }}" class="bo-form-grid">
                    @csrf
                    <label class="bo-field">
                        <span>{{ __('crm.case.guests') }}</span>
                        <input id="crm-tour-guests" type="number" name="guests" min="1" max="99" value="{{ old('guests', $booking->count_of_users) }}" class="form-control" required>
                    </label>
                    <label class="bo-field">
                        <span>{{ __('crm.tour.price') }}</span>
                        <input id="crm-tour-price" type="number" step="0.01" min="0" name="price" value="{{ old('price', $booking->price) }}" class="form-control" required>
                    </label>
                    @if($panel['canReschedule'])
                        <label class="bo-field">
                            <span>{{ __('crm.tour.new_date') }}</span>
                            <input id="crm-tour-date" type="date" name="date" min="{{ now()->toDateString() }}" value="{{ old('date') }}" class="form-control">
                        </label>
                        <label class="bo-check">
                            <input id="crm-tour-mails" type="checkbox" name="send_emails" value="1" class="form-check-input" @checked(old('send_emails'))>
                            <span>{{ __('crm.tour.send_emails') }}</span>
                        </label>
                    @else
                        <p class="bo-hint bo-form-grid__full">{{ __('crm.tour.reschedule_hint') }}</p>
                    @endif
                    <div class="bo-form-grid__actions"><button class="bo-btn bo-btn--primary">{{ __('crm.case.save') }}</button></div>
                </form>
            </details>
        @endif
    @endif
    @include('admin.pages.crm.panels.common')
</section>
