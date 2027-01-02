@use('App\Services\BookingService')
@use('Carbon\Carbon')
@extends('admin.layouts.app')

@section('title', __('admin.page_titles.bookings'))

@section('content')
    <div class="side-app">

        <!-- CONTAINER -->
        <div class="main-container container-fluid">

            <!-- PAGE-HEADER -->
            <div class="page-header">
                <h1 class="page-title">@yield('title')</h1>
                <div class="ms-auto d-flex">
                    <button type="button"
                            class="btn btn-primary ms-3"
                            data-bs-toggle="modal"
                            data-bs-target="#manualBookingModal">
                        <i class="fa fa-plus"></i> Create Booking
                    </button>
                </div>

            </div>
            <!-- PAGE-HEADER END -->
            <!-- Row -->
            <div class="row row-sm">
                <div class="col-lg-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="table-responsive booking-table-responsive booking-table__wrapper booking-table">
                                    <table class="table table-bordered text-nowrap border-bottom" id="booking-datatable">
                                        <thead>
                                        <tr>
                                            <th class="wd-20p border-bottom-0 col-id">ID</th>
                                            <th class="wd-20p border-bottom-0 col-customer">Customer</th>
                                            <th class="wd-15p border-bottom-0">Tour date / Request</th>
                                            <th class="wd-15p border-bottom-0">Price / Shares</th>
                                            <th class="wd-15p border-bottom-0">Status</th>
                                            <th class="wd-20p border-bottom-0">Guide / Tour</th>
                                            <th class="wd-10p border-bottom-0 col-action">Actions</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @foreach($bookings as $booking)
                                            @php
                                                $bookingDateTime = $booking->getFormattedBookingDate('d.m.Y H:i');
                                                $canSendGuideInvoice = $booking->status === 'accepted'
                                                    && $booking->isBookingOver()
                                                    && optional($booking->guiding)->user
                                                    && optional($booking->guiding->user)->email;
                                            @endphp
                                            {{-- @php
                                                $price = $booking->guiding->price_type == 'per_boat' ? $booking->price * $booking->count_of_users : $booking->price;
                                            @endphp --}}
                                            @php
                                                $rowClass = $booking->is_guest
                                                    ? 'booking-table__row booking-table__row--guest'
                                                    : 'booking-table__row booking-table__row--registered';
                                            @endphp
                                            <tr class="{{ $rowClass }}">
                                                <td class="col-id booking-table__cell booking-table__cell--id">
                                                    <div class="booking-table__id">
                                                        <span class="booking-table__id-number">{{ $booking->id }}</span>
                                                        <span class="booking-table__checkout-badge {{ $booking->is_guest ? 'booking-table__checkout-badge--guest' : 'booking-table__checkout-badge--member' }}">
                                                            {{ $booking->is_guest ? 'Guest' : 'Account' }}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="col-customer booking-table__cell booking-table__cell--customer">
                                                    <div class="booking-table__customer-name">
                                                        @if ($booking->user)
                                                            {{ $booking->user->firstname ?? 'Guest' }} {{ $booking->user->lastname ?? '' }}
                                                        @else
                                                            Guest
                                                        @endif
                                                    </div>
                                                    <div class="booking-table__customer-meta">
                                                        {{ $booking->email ?? ($booking->user->email ?? '—') }}
                                                    </div>
                                                    @if($booking->phone)
                                                        <div class="booking-table__customer-meta">
                                                            {{ $booking->phone }}
                                                        </div>
                                                    @endif
                                                </td>
                                                <td class="booking-table__cell booking-table__cell--date">
                                                    <div class="booking-table__checkout">
                                                        <div class="booking-table__checkout-date">
                                                            <i class="fa fa-calendar-alt me-1"></i>
                                                            {{ Carbon::parse($booking->book_date)->format('d.m.Y') }}
                                                        </div>
                                                        <div class="text-muted small mt-1">
                                                            <i class="fa fa-inbox me-1"></i>
                                                            Request: {{ $booking->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? '—' }}
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="booking-table__cell booking-table__cell--money">
                                                    <div class="booking-table__money-row">
                                                        <div class="booking-table__money-line">
                                                            <span class="booking-table__money-label">Total</span>
                                                            <span class="booking-table__money-value">{{ two($booking->getGrossAmount()) }} €</span>
                                                        </div>
                                                        <div class="booking-table__money-line">
                                                            <span class="booking-table__money-label">Guide</span>
                                                            <span class="booking-table__money-value">{{ two($booking->getGuideShareAmount()) }} €</span>
                                                        </div>
                                                        <div class="booking-table__money-line">
                                                            <span class="booking-table__money-label">CaG</span>
                                                            <span class="booking-table__money-value">{{ two($booking->cag_percent) }} €</span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="booking-table__cell booking-table__cell--status">
                                                    @php
                                                        $status = strtolower($booking->status);
                                                        $statusClass = match ($status) {
                                                            'accepted' => 'booking-table__status-pill--accepted',
                                                            'rejected', 'cancelled', 'expired' => 'booking-table__status-pill--danger',
                                                            default => 'booking-table__status-pill--pending',
                                                        };
                                                    @endphp
                                                    <span class="booking-table__status-pill {{ $statusClass }}">
                                                        <i class="fa
                                                            @switch($status)
                                                                @case('accepted') fa-check-circle @break
                                                                @case('rejected') fa-times-circle @break
                                                                @case('cancelled') fa-times-circle @break
                                                                @case('expired') fa-clock @break
                                                                @default fa-hourglass-half
                                                            @endswitch
                                                        me-1"></i>
                                                        {{ strtoupper($booking->status) }}
                                                    </span>
                                                    <div class="booking-table__status-meta">
                                                        @if(empty($statusSummaries[$booking->id]) && $booking->last_employee_id && $booking->employee)
                                                            <span>by {{ $booking->employee->name }}</span>
                                                        @endif
                                                        <button type="button"
                                                                class="btn btn-link p-0 text-muted js-status-summary"
                                                                data-url="{{ route('admin.bookings.status-history', $booking) }}"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#statusHistoryModal"
                                                                title="{{ __('admin.booking_status_history.button') }}">
                                                            <i class="fa fa-stream me-1"></i><span class="js-status-summary-text">{{ $statusSummaries[$booking->id] ?? __('admin.booking_status_history.button') }}</span>
                                                        </button>
                                                        @if($booking->status === 'accepted' && $booking->isBookingOver())
                                                            @if($booking->is_guide_billed)
                                                                <span>Billed to guide</span>
                                                            @else
                                                                <span>To be billed</span>
                                                            @endif
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="booking-table__cell booking-table__cell--guide-tour">
                                                    <div class="booking-table__guide-tour">
                                                        <div class="booking-table__guide-tour-line">
                                                            <span class="booking-table__guide-tour-label">
                                                                <i class="fa fa-user-tie me-1"></i>
                                                            </span>
                                                            <span class="booking-table__guide-tour-value">
                                                                @if($booking->guiding && $booking->guiding->user)
                                                                    <a href="{{route('admin.guides.edit', $booking->guiding->user->id)}}">
                                                                        {{ $booking->guiding->user->full_name }}
                                                                    </a>
                                                                @else
                                                                    <span class="text-muted">N/A</span>
                                                                @endif
                                                            </span>
                                                        </div>
                                                        <div class="booking-table__guide-tour-line">
                                                            <span class="booking-table__guide-tour-label booking-table__guide-tour-label--muted">
                                                                <i class="fa fa-map-marked-alt me-1"></i>
                                                            </span>
                                                            <span class="booking-table__guide-tour-value">
                                                                @if($booking->guiding)
                                                                    <a href="{{route('admin.guidings.edit', $booking->guiding->id)}}">
                                                                        {{$booking->guiding->title}}
                                                                    </a>
                                                                @else
                                                                    <span class="text-muted">N/A</span>
                                                                @endif
                                                            </span>
                                                        </div>
                                                        <div class="booking-table__guide-tour-line">
                                                            <span class="booking-table__guide-tour-label booking-table__guide-tour-label--muted">
                                                                <i class="fa fa-map-pin me-1"></i>
                                                            </span>
                                                            <span class="booking-table__guide-tour-value booking-table__guide-tour-value--location">
                                                                @if($booking->guiding && $booking->guiding->location)
                                                                    {{ $booking->guiding->location }}
                                                                @else
                                                                    <span class="text-muted">N/A</span>
                                                                @endif
                                                            </span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="col-action">
                                                    @include('admin.pages.bookings.partials.row-actions', ['booking' => $booking])
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- End Row -->
        </div>
        <!-- CONTAINER CLOSED -->

    </div>

    @include('admin.pages.bookings.partials.index-tools')
@endsection
