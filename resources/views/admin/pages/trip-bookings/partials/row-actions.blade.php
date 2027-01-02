{{-- Row actions of a trip request: used by the old list and the backoffice list. $request, $offers --}}
@php
    $sourceTitle = $request->getSourceTitle();
    $preferredDateStr = optional($request->preferred_date)->format('Y-m-d');
    $replySubject = 'Re: Booking request'.(! empty($sourceTitle) ? ' – '.$sourceTitle : '').(! empty($preferredDateStr) ? ' ('.$preferredDateStr.')' : '');
@endphp
@unless(isset($offers[$request->id]))
    <form id="offer-from-request-{{ $request->id }}" method="POST" action="{{ route('admin.sales.offers.from-trip-request', $request) }}" class="d-none">@csrf</form>
@endunless
@include('admin.pages.vacation-reviews.partials.request-button', ['booking' => $request, 'url' => route('admin.trip-bookings.review-request', $request), 'part' => 'form'])
@include('admin.partials.booking-link-buttons', ['type' => 'trip', 'id' => $request->id, 'email' => $request->email, 'part' => 'form'])
<div class="btn-group btn-group-sm">
    @if(isset($offers[$request->id]))
        <a href="{{ route('admin.sales.offers.edit', $offers[$request->id]['id']) }}"
           class="btn btn-success"
           data-bs-toggle="tooltip"
           title="{{ __('sales.request.open_offer', ['number' => $offers[$request->id]['number']]) }}"
           aria-label="{{ __('sales.request.open_offer', ['number' => $offers[$request->id]['number']]) }}">
            <i class="fas fa-file-invoice"></i>
        </a>
    @else
        <button type="submit"
                form="offer-from-request-{{ $request->id }}"
                class="btn btn-outline-success"
                data-bs-toggle="tooltip"
                title="{{ __('sales.request.create_offer') }}"
                aria-label="{{ __('sales.request.create_offer') }}">
            <i class="fas fa-file-invoice"></i>
        </button>
    @endif
    <button type="button"
            class="btn btn-outline-info js-view-message"
            data-message="{{ e($request->message) }}"
            data-bs-toggle="modal"
            data-bs-target="#messageModal"
            title="View message">
        <i class="fa fa-eye"></i>
    </button>
    <button type="button"
            class="btn {{ $request->admin_comment ? 'btn-warning' : 'btn-outline-secondary' }}"
            onclick="showTripBookingCommentModal({{ $request->id }})"
            title="Admin comment (internal)">
        <i class="fa fa-comment"></i><span class="d-none d-lg-inline"></span>
    </button>
    @if(!empty($request->email))
        <button type="button"
                class="btn btn-outline-primary js-reply-btn"
                data-id="{{ $request->id }}"
                data-name="{{ e($request->name ?? '') }}"
                data-email="{{ e($request->email) }}"
                data-subject="{{ e($replySubject) }}"
                data-bs-toggle="modal"
                data-bs-target="#replyModal"
                title="Reply">
            <i class="fa fa-reply"></i>
        </button>
        <button type="button"
                class="btn btn-outline-secondary js-history-btn"
                data-url="{{ route('admin.trip-bookings.email-history', $request) }}"
                data-bs-toggle="modal"
                data-bs-target="#historyModal"
                title="Email history">
            <i class="fa fa-history"></i>
        </button>
        @include('admin.pages.vacation-reviews.partials.request-button', ['booking' => $request, 'url' => route('admin.trip-bookings.review-request', $request)])
    @endif
    @include('admin.partials.booking-link-buttons', ['type' => 'trip', 'id' => $request->id, 'email' => $request->email])
</div>
