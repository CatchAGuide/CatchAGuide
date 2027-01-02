{{-- Modals of the trip requests list, shared by the old list and the backoffice list. --}}
@use('App\Models\TripBooking')
<!-- Manual Trip Booking Request Modal -->
<div class="modal fade" id="manualTripBookingModal" tabindex="-1" aria-labelledby="manualTripBookingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="manualTripBookingModalLabel">Create trip booking request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('admin.trip-bookings.store') }}" onsubmit="return validateManualTripBookingForm()">
                @csrf
                <div class="modal-body">
                    <div class="row">
                        <div class="col-lg-7">
                            <div class="card border-0 shadow-sm mb-4 position-relative">
                                <div class="card-header border-0">
                                    <h5 class="mb-0">Trip</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3 position-relative">
                                        <input type="text"
                                               id="trip-search-input"
                                               class="form-control"
                                               placeholder="Select trip…"
                                               autocomplete="off">
                                        <input type="hidden" name="trip_id" id="trip-id-input">

                                        <div id="trip-dropdown"
                                             class="card position-absolute w-100 mt-1 d-none"
                                             style="z-index: 1055; max-height: 260px; overflow-y: auto;">
                                            <div id="trip-dropdown-list"></div>

                                            <div id="trip-dropdown-loading" class="text-center py-2 small text-muted d-none">
                                                Loading trips…
                                            </div>

                                            <div id="trip-dropdown-empty" class="text-center py-2 small text-muted d-none">
                                                No trips found.
                                            </div>
                                        </div>

                                        <div class="text-danger small mt-1 d-none" id="trip-error">
                                            Please select a trip.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card border-0 shadow-sm">
                                <div class="card-header border-0">
                                    <h5 class="mb-0">Request details</h5>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Preferred date</label>
                                            <input type="date"
                                                   name="preferred_date"
                                                   class="form-control"
                                                   min="{{ now()->toDateString() }}"
                                                   max="{{ now()->copy()->addYears(2)->toDateString() }}"
                                                   required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Number of persons</label>
                                            <input type="number" name="number_of_persons" class="form-control" min="1" max="99" value="1" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">Initial status</label>
                                            <select name="status" class="form-control">
                                                @foreach(TripBooking::statusOptions() as $value => $label)
                                                    @continue(in_array($value, ['completed', 'closed', 'lost'], true))
                                                    <option value="{{ $value }}" @selected($value === 'new')>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-12 mb-3">
                                            <label class="form-label">Message</label>
                                            <textarea name="message" rows="3" class="form-control" placeholder="Internal details / guest message (optional)"></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-5">
                            <div class="card border-0 shadow-sm mb-4">
                                <div class="card-header border-0">
                                    <h5 class="mb-0">Guest details</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">Name</label>
                                        <input type="text" name="name" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="email" class="form-control">
                                    </div>
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label">Country code</label>
                                            <input type="text" name="phone_country_code" class="form-control" value="+49">
                                        </div>
                                        <div class="col-md-8 mb-3">
                                            <label class="form-label">Phone</label>
                                            <input type="text" name="phone" class="form-control">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card border-0 shadow-sm">
                                <div class="card-header border-0">
                                    <h5 class="mb-0">How this works</h5>
                                </div>
                                <div class="card-body">
                                    <ul class="list-unstyled mb-0">
                                        <li class="mb-2">
                                            <strong>DB only:</strong>
                                            This creates a booking request record without triggering email flows.
                                        </li>
                                        <li class="mb-0">
                                            <strong>Source:</strong>
                                            The request is linked to the selected trip as <code>source_type=trip</code>.
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        Create request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Message Modal -->
<div class="modal fade" id="messageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Message</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="js-message-text" style="white-space: pre-wrap;"></div>
            </div>
        </div>
    </div>
</div>

<!-- Reply Modal -->
<div class="modal fade" id="replyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.trip-bookings.reply') }}" id="tripReplyForm">
                @csrf
                <input type="hidden" name="trip_booking_id" id="replyTripBookingId">
                <div class="modal-header">
                    <h5 class="modal-title">Reply</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">To</label>
                        <input type="text" class="form-control" id="replyTo" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subject</label>
                        <input type="text" name="subject" class="form-control" id="replySubject" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Message</label>
                        <textarea name="body" class="form-control" id="trip_reply_body" rows="10" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Send</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- History Modal -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Email history</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="js-history-loading text-muted">Loading…</div>
                <div class="js-history-empty text-muted d-none">No emails yet.</div>
                <div class="js-history-list d-none"></div>
            </div>
        </div>
    </div>
</div>

<!-- Admin comment modal (trip booking request) -->
<div class="modal fade" id="tripBookingCommentModal" tabindex="-1" aria-labelledby="tripBookingCommentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tripBookingCommentModalLabel">Comment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="trip-booking-comment-id" value="">
                <label for="trip-booking-comment-text" class="form-label">Internal notes (plain text)</label>
                <textarea class="form-control" id="trip-booking-comment-text" rows="6" placeholder="Contacted guest, follow-ups, open todos…"></textarea>
                <p class="form-text text-muted small mb-0">Not sent to guests.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="saveTripBookingComment()">Save</button>
            </div>
        </div>
    </div>
</div>
@include('admin.partials.booking-status-history')
