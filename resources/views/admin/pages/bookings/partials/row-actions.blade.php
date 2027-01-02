{{-- Row actions of a tour booking: used by the old list (admin.pages.bookings.index) and the backoffice list. $booking --}}
@use('App\Services\BookingService')
@php
    $bookingDateTime = $booking->getFormattedBookingDate('d.m.Y H:i');
    $canSendGuideInvoice = $booking->status === 'accepted'
        && $booking->isBookingOver()
        && optional($booking->guiding)->user
        && optional($booking->guiding->user)->email;
@endphp
<div class="booking-table__actions">
    {{-- Primary inline actions --}}
    <div class="booking-table__actions-inline">
        @if($booking->status == 'pending')
            <a href="{{ route('booking.accept', $booking->token) }}" class="btn btn-success btn-compact-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Accept booking">
                <i class="fa fa-check"></i>
            </a>
            <a href="{{ route('booking.reject', $booking->token) }}" class="btn btn-danger btn-compact-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Cancel / reject booking">
                <i class="fa fa-times-circle"></i>
            </a>
        @endif
        @if($booking->status === 'accepted')
            @if(!$booking->isBookingOver())
                <a href="javascript:void(0)" class="btn btn-danger btn-compact-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Reject booking" onclick="adminChangeBookingStatus({{ $booking->id }}, 'rejected', 'Reject this accepted booking? The guest and guide will be notified by email.')">
                    <i class="fa fa-times-circle"></i>
                </a>
            @endif
            <a href="javascript:void(0)" class="btn btn-dark btn-compact-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Cancel booking" onclick="adminChangeBookingStatus({{ $booking->id }}, 'cancelled', 'Cancel this accepted booking? The guest and guide will be notified by email and any pending booking-confirmation emails will be cancelled.')">
                <i class="fa fa-ban"></i>
            </a>
        @endif
        <a href="javascript:void(0)" class="btn btn-secondary btn-compact-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Edit booking" onclick="showEditBookingModal({{ $booking->id }})">
            <i class="fa fa-pen"></i>
        </a>
        <a href="javascript:deleteResource('{{ route('admin.bookings.destroy', $booking, false) }}')" class="btn btn-danger btn-compact-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="Delete booking">
            <i class="fa fa-trash"></i>
        </a>
    </div>

    {{-- More actions in a compact bubble menu --}}
    <div class="dropdown booking-table__more">
        <button class="btn btn-light btn-compact-icon booking-table__more-toggle" type="button" id="booking-more-{{ $booking->id }}" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fa fa-ellipsis-h"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end booking-table__more-menu" aria-labelledby="booking-more-{{ $booking->id }}">
            @if(in_array($booking->status, BookingService::adminReschedulableStatuses(), true))
                <li>
                    <button class="dropdown-item" type="button" onclick="showRescheduleBookingModal({{ $booking->id }})">
                        <i class="fa fa-calendar-day me-2"></i> Reschedule date
                    </button>
                </li>
            @endif
            <li>
                <button class="dropdown-item" type="button" onclick="showBookingNotesModal({{ $booking->id }})">
                    <i class="fa fa-sticky-note me-2"></i> Notes
                </button>
            </li>
            <li>
                <button class="dropdown-item" type="button" onclick="showEmailPreview({{ $booking->id }})">
                    <i class="fa fa-envelope me-2"></i> Preview emails
                </button>
            </li>
            <li>
                <button class="dropdown-item" type="button" onclick="showResendModal(
                    {{ $booking->id }},
                    {{ json_encode($booking->user ? ($booking->user->firstname . ' ' . $booking->user->lastname) : ($booking->firstname . ' ' . $booking->lastname)) }},
                    {{ json_encode($booking->email ?: ($booking->user ? $booking->user->email : '')) }},
                    {{ json_encode($booking->guiding && $booking->guiding->user ? ($booking->guiding->user->firstname . ' ' . $booking->guiding->user->lastname) : 'N/A') }},
                    {{ json_encode($booking->guiding && $booking->guiding->user ? $booking->guiding->user->email : '') }}
                )">
                    <i class="fa fa-paper-plane me-2"></i> Resend booking emails
                </button>
            </li>
            @if($guestLinkEmail = $booking->customerEmail())
                <li>
                    <form method="POST" action="{{ route('admin.booking-links.send', ['type' => 'tour', 'id' => $booking->id]) }}" onsubmit="return confirm(@js(__('guest_bookings.admin.confirm_send', ['email' => $guestLinkEmail])));">
                        @csrf
                        <button class="dropdown-item" type="submit"><i class="fa fa-link me-2"></i> {{ __('guest_bookings.admin.send') }}</button>
                    </form>
                </li>
                <li>
                    <form method="POST" action="{{ route('admin.booking-links.revoke', ['type' => 'tour', 'id' => $booking->id]) }}" onsubmit="return confirm(@js(__('guest_bookings.admin.confirm_revoke', ['email' => $guestLinkEmail])));">
                        @csrf
                        <button class="dropdown-item" type="submit"><i class="fa fa-unlink me-2"></i> {{ __('guest_bookings.admin.revoke') }}</button>
                    </form>
                </li>
            @endif
            @if($canSendGuideInvoice)
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button class="dropdown-item" type="button" onclick="showInvoiceConfirmModal(
                        {{ $booking->id }},
                        {{ json_encode($booking->guiding->user->full_name ?? 'N/A') }},
                        {{ json_encode($booking->guiding->user->email ?? 'N/A') }},
                        {{ json_encode($bookingDateTime ?: 'N/A') }},
                        {{ json_encode(two($booking->price) . ' €') }},
                        {{ json_encode(two($booking->price - $booking->cag_percent) . ' €') }},
                        {{ json_encode(two($booking->cag_percent) . ' €') }}
                    )">
                        <i class="fa fa-receipt me-2"></i> Send guide invoice
                    </button>
                </li>
                <li>
                    @if($booking->is_guide_billed)
                        <button class="dropdown-item" type="button" onclick="updateGuideBillingStatus({{ $booking->id }}, false)">
                            <i class="fa fa-undo me-2"></i> Unmark as billed
                        </button>
                    @else
                        <button class="dropdown-item" type="button" onclick="updateGuideBillingStatus({{ $booking->id }}, true)">
                            <i class="fa fa-check-circle me-2"></i> Mark as billed
                        </button>
                    @endif
                </li>
            @endif
        </ul>
    </div>
</div>
