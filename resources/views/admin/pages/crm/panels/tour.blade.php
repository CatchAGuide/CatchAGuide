{{-- Phase 3: the booking behind a tour case. --}}
<section class="card" aria-labelledby="crm-panel">
    <div class="card-header"><h2 id="crm-panel" class="card-title mb-0">{{ __('crm.tour.heading') }}</h2></div>
    <div class="card-body">
        @if(! $panel['booking'])
            <p class="text-muted mb-0">{{ __('crm.tour.no_booking') }}</p>
        @else
            @php($booking = $panel['booking'])
            @if($panel['expiresAt'])
                <div class="alert {{ $panel['runningOut'] ? 'alert-danger' : 'alert-warning' }} py-2">
                    {{ __('crm.tour.deadline', ['date' => $panel['expiresAt']->format('d.m.Y H:i')]) }}
                </div>
            @endif
            <dl class="row mb-3">
                <dt class="col-sm-4">{{ __('crm.tour.booking') }}</dt>
                <dd class="col-sm-8">#{{ $booking->id }} · {{ $booking->booking_number ?? '–' }} · {{ $booking->status ?: '–' }}</dd>
                <dt class="col-sm-4">{{ __('crm.tour.guide') }}</dt>
                <dd class="col-sm-8">
                    {{ trim(($panel['guide']?->firstname ?? '').' '.($panel['guide']?->lastname ?? '')) ?: '–' }}
                    @if($panel['guide']?->email) · <a href="mailto:{{ $panel['guide']->email }}">{{ $panel['guide']->email }}</a>@endif
                    @if($panel['guide']?->phone) · {{ $panel['guide']->phone }}@endif
                </dd>
                <dt class="col-sm-4">{{ __('crm.tour.date') }}</dt><dd class="col-sm-8">{{ $panel['bookingDate']?->format('d.m.Y') ?? '–' }}</dd>
                <dt class="col-sm-4">{{ __('crm.case.guests') }}</dt><dd class="col-sm-8">{{ $booking->count_of_users }}</dd>
                <dt class="col-sm-4">{{ __('crm.tour.price') }}</dt><dd class="col-sm-8">{{ number_format((float) $booking->price, 2, ',', '.') }} €</dd>
                @if($booking->additional_information)
                    <dt class="col-sm-4">{{ __('crm.tour.message') }}</dt><dd class="col-sm-8 text-break">{!! nl2br(e($booking->additional_information)) !!}</dd>
                @endif
            </dl>

            @if($panel['canAccept'] || $panel['declineUrl'])
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @if($panel['canAccept'])
                        <form method="POST" action="{{ route('admin.sales.crm.cases.tour.accept', $case) }}">
                            @csrf
                            <button class="btn btn-success btn-sm">{{ __('crm.tour.accept_for_guide') }}</button>
                        </form>
                    @endif
                    @if($panel['declineUrl'])
                        <a href="{{ $panel['declineUrl'] }}" target="_blank" rel="noopener" class="btn btn-outline-danger btn-sm">{{ __('crm.tour.decline_for_guide') }}</a>
                    @endif
                </div>
            @endif

            @if($panel['canEdit'])
                <details>
                    <summary class="mb-2">{{ __('crm.tour.edit.heading') }}</summary>
                    <form method="POST" action="{{ route('admin.sales.crm.cases.tour.update', $case) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="crm-tour-guests">{{ __('crm.case.guests') }}</label>
                            <input id="crm-tour-guests" type="number" name="guests" min="1" max="99" value="{{ old('guests', $booking->count_of_users) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small mb-1" for="crm-tour-price">{{ __('crm.tour.price') }}</label>
                            <input id="crm-tour-price" type="number" step="0.01" min="0" name="price" value="{{ old('price', $booking->price) }}" class="form-control form-control-sm" required>
                        </div>
                        @if($panel['canReschedule'])
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1" for="crm-tour-date">{{ __('crm.tour.new_date') }}</label>
                                <input id="crm-tour-date" type="date" name="date" min="{{ now()->toDateString() }}" value="{{ old('date') }}" class="form-control form-control-sm">
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="form-check">
                                    <input id="crm-tour-mails" type="checkbox" name="send_emails" value="1" class="form-check-input" @checked(old('send_emails'))>
                                    <label class="form-check-label small" for="crm-tour-mails">{{ __('crm.tour.send_emails') }}</label>
                                </div>
                            </div>
                        @else
                            <p class="col-12 small text-muted mb-0">{{ __('crm.tour.reschedule_hint') }}</p>
                        @endif
                        <div class="col-12"><button class="btn btn-primary btn-sm">{{ __('crm.case.save') }}</button></div>
                    </form>
                </details>
            @endif
        @endif
        @include('admin.pages.crm.panels.common')
    </div>
</section>
