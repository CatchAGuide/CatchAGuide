{{-- Modals of the camp requests list, shared by the old list and the backoffice list. --}}
@use('App\Models\CampVacationBooking')
<!-- Manual Camp/Vacation Booking Request Modal -->
<div class="modal fade" id="manualCampVacationBookingModal" tabindex="-1" aria-labelledby="manualCampVacationBookingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="manualCampVacationBookingModalLabel">Create camp/vacation booking request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="{{ route('admin.camp-vacation-bookings.store') }}" onsubmit="return validateManualCampVacationBookingForm()">
                @csrf
                <div class="modal-body">
                    <div class="row">
                        <div class="col-lg-7">
                            <div class="card border-0 shadow-sm mb-4 position-relative">
                                <div class="card-header border-0">
                                    <h5 class="mb-0">Camp / Vacation</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3 position-relative">
                                        <input type="text"
                                               id="source-search-input"
                                               class="form-control"
                                               placeholder="Select camp or vacation…"
                                               autocomplete="off">
                                        <input type="hidden" name="source_type" id="source-type-input">
                                        <input type="hidden" name="source_id" id="source-id-input">

                                        <div id="source-dropdown"
                                             class="card position-absolute w-100 mt-1 d-none"
                                             style="z-index: 1055; max-height: 260px; overflow-y: auto;">
                                            <div id="source-dropdown-list"></div>

                                            <div id="source-dropdown-loading" class="text-center py-2 small text-muted d-none">
                                                Loading…
                                            </div>

                                            <div id="source-dropdown-empty" class="text-center py-2 small text-muted d-none">
                                                No results found.
                                            </div>
                                        </div>

                                        <div class="text-danger small mt-1 d-none" id="source-error">
                                            Please select a camp or vacation.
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
                                                @foreach(CampVacationBooking::statusOptions() as $value => $label)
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
                                            The request is linked to the selected camp/vacation via <code>source_type</code>/<code>source_id</code>.
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="messageModal" tabindex="-1" aria-labelledby="messageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="messageModalLabel">Booking request message</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="messageModalContent" style="white-space: pre-wrap; word-break: break-word;"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="replyModal" tabindex="-1" aria-labelledby="replyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.camp-vacation-bookings.reply') }}" id="replyForm">
                @csrf
                <input type="hidden" name="camp_vacation_booking_id" id="reply_booking_id" value="{{ old('camp_vacation_booking_id') }}">
                <input type="hidden" name="recipient_display" id="reply_recipient_hidden" value="{{ old('recipient_display') }}">

                <div class="modal-header">
                    <h5 class="modal-title" id="replyModalLabel">Reply to booking request</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Recipient</label>
                        <input type="text" class="form-control" id="reply_recipient_display" value="{{ old('recipient_display') }}" readonly>
                    </div>

                    <div class="mb-3">
                        <label for="reply_subject" class="form-label">Subject</label>
                        <input type="text" class="form-control" id="reply_subject" name="subject" value="{{ old('subject', 'Re: Your booking request') }}" required>
                    </div>

                    <div class="mb-3">
                        <label for="reply_body" class="form-label">Message</label>
                        <textarea class="form-control" id="reply_body" name="body" rows="12" required>{{ old('body') }}</textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Send Email</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="historyModalLabel">Email history</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="historyLoading" class="text-muted">Loading…</div>
                <div id="historyEmpty" class="text-muted d-none">No emails sent yet.</div>
                <div id="historyList" class="d-none"></div>
            </div>
        </div>
    </div>
</div>
<!-- Admin comment modal (camp/vacation booking request) -->
<div class="modal fade" id="campBookingCommentModal" tabindex="-1" aria-labelledby="campBookingCommentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="campBookingCommentModalLabel">Comment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="camp-booking-comment-id" value="">
                <label for="camp-booking-comment-text" class="form-label">Internal notes (plain text)</label>
                <textarea class="form-control" id="camp-booking-comment-text" rows="6" placeholder="Contacted guest, follow-ups, open todos…"></textarea>
                <p class="form-text text-muted small mb-0">Not sent to guests.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="saveCampBookingComment()">Save</button>
            </div>
        </div>
    </div>
</div>
@include('admin.partials.booking-status-history')
