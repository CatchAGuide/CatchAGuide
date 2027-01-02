<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RescheduleBookingRequest;
use App\Http\Requests\Admin\StoreManualBookingRequest;
use App\Models\Booking;
use App\Models\EmailLog;
use App\Models\BlockedEvent;
use App\Models\Guiding;
use App\Models\UserGuest;
use App\Models\FinanceItem;
use App\Models\FinanceItemEvent;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use App\Mail\Guest\GuestBookingRequestMail;
use App\Mail\Guide\GuideBookingRequestMail;
use App\Mail\Guide\GuideInvoiceMail;
use App\Events\BookingStatusChanged;
use App\Services\BookingService;
use App\Services\Booking\BookingStatusHistory;
use App\Services\Booking\QueuedBookingJobPurger;
use InvalidArgumentException;
use Exception;
use Illuminate\Support\Facades\Log;
use stdClass;
use App\Services\Backoffice\Lists\TourBookingList;
use App\Support\Backoffice\AdminShell;

class BookingsController extends Controller
{
    public function index(BookingStatusHistory $history, Request $request, TourBookingList $list)
    {
        // The backoffice pages and filters on the server (the old page loads every booking).
        if (AdminShell::isBackoffice()) {
            return view('backoffice.pages.bookings.tours', $list->build($request));
        }

        $booking = Booking::with('employee', 'guiding.user', 'blocked_event', 'calendar_schedule', 'latestStatusChange.employee')
            ->orderBy('created_at', 'DESC')
            ->get();

        return view('admin.pages.bookings.index', [
            'bookings' => $booking,
            'statusSummaries' => $booking->mapWithKeys(fn (Booking $item) => [$item->id => $history->summary($item)]),
        ]);
    }

    public function statusHistory(Booking $booking, BookingStatusHistory $history)
    {
        return response()->json([
            'success' => true,
            'items' => $history->timeline($booking),
        ]);
    }

    public function create()
    {
        $guidings = Guiding::with('user')
            ->orderBy('title')
            ->get(['id', 'title', 'location', 'user_id']);

        return view('admin.pages.bookings.create', [
            'guidings' => $guidings,
        ]);
    }

    public function store(StoreManualBookingRequest $request, BookingService $bookingService, BookingStatusHistory $history)
    {
        $data = $request->validated();

        $guiding = Guiding::with('user')->findOrFail($data['guiding_id']);

        // For admin manual bookings we always create/use a guest user
        $guestUser = UserGuest::firstOrCreate(
            ['email' => $data['guest_email']],
            [
                'firstname' => $data['guest_name'],
                'lastname' => '',
                'phone' => $data['guest_phone'] ?? '',
                'phone_country_code' => $data['guest_phone_country_code'] ?? '',
                'language' => app()->getLocale(),
            ]
        );

        $bookingData = [
            'persons' => $data['number_of_guests'],
            'selected_date' => $data['date'],
            'selected_time' => $data['time'] ?? '00:00',
            'total_price' => $data['price_override'] ?? (float) $guiding->price,
            'total_extra_price' => 0,
            'extras_serialized' => null,
            'phone_full' => ($data['guest_phone_country_code'] ?? '') . ' ' . ($data['guest_phone'] ?? ''),
            'phone_country_code' => $data['guest_phone_country_code'] ?? '',
            'email' => $data['guest_email'],
            'language' => app()->getLocale(),
            'guiding_price_for_fee' => $data['price_override'] ?? (float) $guiding->price,
            'status' => $data['status'] ?? 'pending',
        ];

        if (!empty($data['notes'])) {
            $bookingData['additional_information'] = $data['notes'];
        }

        $booking = $bookingService->createGuidingBooking(
            $bookingData,
            $guiding,
            $guestUser,
            true,
            sendEmails: (bool) ($data['send_emails'] ?? true),
            createdById: auth('employees')->id(),
            createdSource: 'admin'
        );

        $employee = auth('employees')->user();
        $history->created($booking, $employee instanceof Employee ? $employee : null);

        return redirect()
            ->route('admin.bookings.index')
            ->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.booking')]));
    }

    public function show(Booking $booking)
    {
        //
    }

    public function edit(Booking $booking)
    {
        $allowedStatusOptions = $this->allowedStatusTargets($booking);

        // Only return the necessary fields for editing
        return response()->json([
            'id' => $booking->id,
            'email' => $booking->email,
            'phone' => $booking->phone,
            'status' => $booking->status,
            'admin_comment' => $booking->admin_comment,
            'allowed_status_edit' => !empty($allowedStatusOptions),
            'allowed_status_options' => $allowedStatusOptions,
        ]);
    }

    /**
     * Which target statuses an admin may move a booking to, given its current status.
     * An already-accepted booking may only be rejected or cancelled from here (never
     * silently reset to pending/accepted again). Once the tour date has passed,
     * rejecting no longer makes sense (nothing left to decline), but the booking can
     * still be cancelled — e.g. to correct billing/records after the fact.
     */
    private function allowedStatusTargets(Booking $booking): array
    {
        if (in_array($booking->status, ['pending', 'rejected', 'cancelled', 'expired'], true)) {
            return ['pending', 'accepted', 'rejected', 'expired', 'cancelled'];
        }

        if ($booking->status === 'accepted') {
            return $booking->isBookingOver()
                ? ['accepted', 'cancelled']
                : ['accepted', 'rejected', 'cancelled'];
        }

        return [];
    }

    public function update(Request $request, Booking $booking, QueuedBookingJobPurger $queuedJobPurger)
    {
        $data = $request->validate([
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:255',
            'status' => 'nullable|string|in:pending,accepted,rejected,expired,cancelled',
            'admin_comment' => 'nullable|string|max:10000',
        ]);

        $updated = false;
        $statusChanged = false;
        $previousStatus = $booking->status;

        if (isset($data['email'])) {
            $booking->email = $data['email'];
            $updated = true;
        }
        if (isset($data['phone'])) {
            $booking->phone = $data['phone'];
            $updated = true;
        }
        if (array_key_exists('admin_comment', $data)) {
            $booking->admin_comment = $data['admin_comment'];
            $updated = true;
        }
        if (isset($data['status'])) {
            $allowedTargets = $this->allowedStatusTargets($booking);
            if (in_array($data['status'], $allowedTargets, true)) {
                $booking->status = $data['status'];
                $statusChanged = $data['status'] !== $previousStatus;
                $updated = true;
            }
        }

        if ($updated) {
            $booking->save();

            if ($statusChanged && $booking->status === 'accepted') {
                // Update blocked_event type to 'booking' (same as email acceptance flow)
                $blockedEvent = BlockedEvent::find($booking->blocked_event_id);
                if ($blockedEvent) {
                    $blockedEvent->type = 'booking';
                    $blockedEvent->save();
                }

                // Fire the BookingStatusChanged event to trigger email notifications
                event(new BookingStatusChanged($booking, 'accepted'));
            }

            // Only an already-accepted booking moving to rejected/cancelled needs the
            // full notification + queue-cleanup flow here: pending bookings are
            // rejected through the guide/admin token flow (with its own emails), and
            // this modal's other transitions are silent admin data corrections.
            if ($statusChanged && $previousStatus === 'accepted' && in_array($booking->status, ['rejected', 'cancelled'], true)) {
                event(new BookingStatusChanged($booking, $booking->status));

                // The earlier acceptance may still have a queued listener/mail job
                // sitting in the jobs table; make sure it never fires after this.
                $queuedJobPurger->purge($booking);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking updated successfully.',
            'booking' => [
                'id' => $booking->id,
                'email' => $booking->email,
                'phone' => $booking->phone,
                'status' => $booking->status,
                'admin_comment' => $booking->admin_comment,
            ]
        ]);
    }

    public function destroy(Booking $booking)
    {
        $booking->delete();
        return redirect()->back();
    }

    public function rescheduleData(Booking $booking)
    {
        $booking->loadMissing(['guiding.user']);

        if (!in_array($booking->status, BookingService::adminReschedulableStatuses(), true)) {
            return response()->json([
                'success' => false,
                'message' => 'Only pending, rejected, or cancelled bookings can be rescheduled.',
            ], 422);
        }

        if (!$booking->guiding) {
            return response()->json([
                'success' => false,
                'message' => 'Booking has no associated guiding.',
            ], 422);
        }

        $alternativeDates = [];
        if (!empty($booking->alternative_dates)) {
            $decoded = json_decode($booking->alternative_dates, true);
            if (is_array($decoded)) {
                $alternativeDates = array_values($decoded);
            }
        }

        $guestUser = $booking->user;
        $guestName = $guestUser
            ? trim(($guestUser->firstname ?? '') . ' ' . ($guestUser->lastname ?? ''))
            : 'Guest';
        if ($guestName === '') {
            $guestName = 'Guest';
        }

        $guideUser = $booking->guiding->user;

        return response()->json([
            'success' => true,
            'booking' => [
                'id' => $booking->id,
                'status' => $booking->status,
                'book_date' => $booking->book_date
                    ? Carbon::parse($booking->book_date)->toDateString()
                    : null,
                'count_of_users' => $booking->count_of_users,
                'alternative_dates' => $alternativeDates,
                'guest_name' => $guestName,
                'guest_email' => $booking->email ?: ($guestUser->email ?? null),
                'phone' => $booking->phone,
                'is_guest' => (bool) $booking->is_guest,
                'total_price' => two($booking->getGrossAmount()),
                'created_at' => $booking->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            ],
            'guiding' => [
                'id' => $booking->guiding->id,
                'title' => $booking->guiding->title,
                'location' => $booking->guiding->location,
                'guide_name' => $guideUser?->full_name,
                'guide_email' => $guideUser?->email,
            ],
            'blocked_events' => $booking->guiding->getBlockedEvents($booking->blocked_event_id),
        ]);
    }

    public function rescheduleInPlace(
        RescheduleBookingRequest $request,
        Booking $booking,
        BookingService $bookingService
    ) {
        $booking->loadMissing(['guiding.user']);

        try {
            $sendEmails = $request->boolean('send_emails', true);

            $booking = $bookingService->rescheduleGuidingBookingInPlace(
                $booking,
                $request->input('selected_date'),
                sendEmails: false,
                employeeId: auth('employees')->id(),
                createdSource: 'admin'
            );

            if ($sendEmails) {
                $this->sendBookingRequestEmails($booking, force: true);
            }

            $message = $sendEmails
                ? 'Booking rescheduled successfully. Status is pending and booking-request emails were sent.'
                : 'Booking rescheduled successfully. Status is pending. No emails were sent.';

            return response()->json([
                'success' => true,
                'message' => $message,
                'emails_sent' => $sendEmails,
                'booking' => [
                    'id' => $booking->id,
                    'status' => $booking->status,
                    'book_date' => $booking->book_date
                        ? Carbon::parse($booking->book_date)->toDateString()
                        : null,
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Admin in-place booking reschedule failed: ' . $e->getMessage(), [
                'booking_id' => $booking->id ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to reschedule booking: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function sendBookingRequestEmails(Booking $booking, bool $force = false)
    {
        try {
            // Validate booking has required relationships
            if (!$booking->guiding) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking does not have associated guiding information.'
                ], 400);
            }
            
            if (!$booking->guiding->user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking guiding does not have associated guide user.'
                ], 400);
            }
            
            $user = $booking->user ?? (object)['firstname' => $booking->firstname, 'lastname' => $booking->lastname];
            $guide = $booking->guiding->user;
            $guiding = $booking->guiding;
            
            $guestEmail = $booking->customerEmail();
            $guideEmail = $guide->email;
            
            // Validate we have email addresses
            if (!$guestEmail) {
                return response()->json([
                    'success' => false,
                    'message' => 'No guest email address found for this booking.'
                ], 400);
            }
            
            if (!$guideEmail) {
                return response()->json([
                    'success' => false,
                    'message' => 'No guide email address found for this booking.'
                ], 400);
            }
            
            $emailsSent = [];
            $emailsSkipped = [];
            
            // Check and send guest booking request email
            $guestEmailLog = !$force && CheckEmailLog('guest_booking_request', 'booking_' . $booking->id, $guestEmail);
            if (!$guestEmailLog) {
                Mail::to($guestEmail)->send(new GuestBookingRequestMail($booking, $user, $guiding, $guide));
                $emailsSent[] = 'Guest email sent to ' . $guestEmail;
            } else {
                $emailsSkipped[] = 'Guest email already sent to ' . $guestEmail;
            }
            
            // Check and send guide booking request email
            $guideEmailLog = !$force && CheckEmailLog('guide_booking_request', 'guide_' . $guide->id . '_booking_' . $booking->id, $guideEmail);
            if (!$guideEmailLog) {
                Mail::to($guideEmail)->locale($guide->language ?? app()->getLocale())->send(new GuideBookingRequestMail($booking, $user, $guiding, $guide));
                $emailsSent[] = 'Guide email sent to ' . $guideEmail;
            } else {
                $emailsSkipped[] = 'Guide email already sent to ' . $guideEmail;
            }
            
            $message = '';
            if (!empty($emailsSent)) {
                $message .= 'Emails sent successfully: ' . implode(', ', $emailsSent) . '. ';
            }
            if (!empty($emailsSkipped)) {
                $message .= 'Emails skipped (already sent): ' . implode(', ', $emailsSkipped) . '.';
            }
            
            return response()->json([
                'success' => true,
                'message' => $message,
                'emails_sent' => count($emailsSent),
                'emails_skipped' => count($emailsSkipped)
            ]);
            
        } catch (Exception $e) {
            Log::error('Error sending booking request emails: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error sending emails: ' . $e->getMessage()
            ], 500);
        }
    }

    public function sendGuideInvoice(Booking $booking)
    {
        try {
            if ($booking->status !== 'accepted') {
                return response()->json([
                    'success' => false,
                    'message' => 'Invoice can only be sent for accepted bookings.'
                ], 422);
            }

            if (!$booking->isBookingOver()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invoice can only be sent after the booked guiding date has passed.'
                ], 422);
            }

            if (!$booking->guiding || !$booking->guiding->user) {
                return response()->json([
                    'success' => false,
                    'message' => 'No guide is associated with this booking.'
                ], 400);
            }

            $guide = $booking->guiding->user;
            $guideEmail = $guide->email;

            if (!$guideEmail) {
                return response()->json([
                    'success' => false,
                    'message' => 'No guide email address found for this booking.'
                ], 400);
            }

            $emailLogExists = CheckEmailLog(
                'guide_booking_invoice',
                'booking_' . $booking->id,
                $guideEmail
            );

            if ($emailLogExists) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invoice email was already sent in the last 24 hours for this booking.'
                ], 409);
            }

            Mail::to($guideEmail)
                ->locale($guide->language ?? app()->getLocale())
                ->send(new GuideInvoiceMail($booking));

            $booking->guide_invoice_sent_at = now();
            $booking->save();

            // Keep finance_items in sync (canonical invoice/paid tracking lives there)
            $financeItem = $booking->financeItem()->firstOrCreate([], [
                'invoice_status' => 'not_sent',
                'paid_status' => 'unpaid',
            ]);
            $financeItem->invoice_status = 'sent';
            $financeItem->invoice_sent_at = $financeItem->invoice_sent_at ?? $booking->guide_invoice_sent_at;
            $financeItem->invoice_due_at = $financeItem->invoice_due_at ?? now()->addDays((int) config('finance.invoice_due_days', 10));
            $financeItem->save();

            $actorId = auth('employees')->id();
            FinanceItemEvent::create([
                'finance_item_id' => $financeItem->id,
                'event_type' => 'invoice_sent_email',
                'payload' => ['booking_id' => $booking->id],
                'actor_type' => $actorId ? Employee::class : null,
                'actor_id' => $actorId,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Invoice email sent successfully to ' . $guideEmail . '.'
            ]);
        } catch (Exception $e) {
            Log::error('Error sending guide invoice email: ' . $e->getMessage(), [
                'booking_id' => $booking->id ?? null
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error sending invoice email: ' . $e->getMessage()
            ], 500);
        }
    }

    public function updateGuideBillingStatus(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'is_guide_billed' => 'required|boolean',
        ]);

        if ($booking->status !== 'accepted' || !$booking->isBookingOver()) {
            return response()->json([
                'success' => false,
                'message' => 'Billing status can only be updated for completed accepted bookings.'
            ], 422);
        }

        $booking->is_guide_billed = (bool) $data['is_guide_billed'];
        $booking->guide_billed_at = $booking->is_guide_billed ? now() : null;
        $booking->save();

        return response()->json([
            'success' => true,
            'message' => $booking->is_guide_billed
                ? 'Booking marked as billed.'
                : 'Booking marked as not billed.',
            'is_guide_billed' => (bool) $booking->is_guide_billed,
        ]);
    }

    public function guideInvoicePreview(Booking $booking)
    {
        try {
            if (!$booking->guiding || !$booking->guiding->user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Guide information is not available for this booking.'
                ], 422);
            }

            $user = $booking->user ?? (object) [
                'firstname' => $booking->firstname,
                'lastname' => $booking->lastname
            ];
            $guide = $booking->guiding->user;
            $guiding = $booking->guiding;

            $guideInvoiceEmail = view('mails.guide.guide_invoice', compact(
                'booking',
                'user',
                'guide',
                'guiding'
            ))->render();

            return response()->json([
                'success' => true,
                'html' => $guideInvoiceEmail
            ]);
        } catch (Exception $e) {
            Log::error('Error rendering guide invoice preview: ' . $e->getMessage(), [
                'booking_id' => $booking->id ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to render invoice preview.'
            ], 500);
        }
    }


    public function emailPreview(Booking $booking)
    {
        // Get the necessary data for the email templates
        $user = $booking->user ?? (object)['firstname' => $booking->firstname, 'lastname' => $booking->lastname];
        $guide = $booking->guiding->user;
        $guiding = $booking->guiding;
        
        // Prepare data for the booking request email
        $guideName = $guide->firstname;
        $textNote = __('emails.guest_booking_request_text_1');
        $textNote = str_replace('[Guide Name]', $guideName, $textNote);
        
        $formattedDate = date('F j, Y', strtotime($booking->book_date));
        $textNote = str_replace('[Date]', $formattedDate, $textNote);
        
        $textNote = str_replace('[Location]', $guiding->location, $textNote);
        
        $alternativeText = __('emails.guest_booking_request_text_5');
        $alternativeText = str_replace('[Guide Name]', $guideName, $alternativeText);
        
        
        // Render the guest email templates
        $bookingRequestEmail = view('mails.guest.guest_booking_request', compact(
            'user', 'guide', 'guiding', 'booking', 'textNote', 'alternativeText'
        ))->render();
        
        $expiredBookingEmail = view('mails.guest.guest_expired_booking', compact(
            'user', 'guide', 'guiding', 'booking'
        ))->render();
        
        // Initialize optional email templates as null
        $acceptedBookingEmail = null;
        $rejectedBookingEmail = null;
        $cancelledBookingEmail = null;
        $tourReminderEmail = null;
        $guestReviewEmail = null;
        
        if ($booking->status === 'rejected') {
            try {
                $rejection = $booking;
                $text = __('emails.guest_booking_request_cancelled_text_1');
                $text = str_replace('[Guide Name]', $guideName, $text);

                $formattedDate = date('F j, Y', strtotime($booking->book_date));
                $text = str_replace('[Date]', $formattedDate, $text);

                $text = str_replace('[Location]', $guiding->location, $text);

                $rejection->guideName = $guideName;
                $rejection->textNote = $text;
                
                $textProvide = __('emails.guest_booking_request_cancelled_text_4');
                $textProvide = str_replace('[Guide Name]', $guideName, $textProvide);

                $rejection->alternativeText = $textProvide;
                $rejection->alternativeDates = json_decode($rejection->alternative_dates);

                $rejectedBookingEmail = view('mails.guest.rejected_mail', [
                    'user' => $user,
                    'guide' => $guide,
                    'guiding' => $guiding,
                    'booking' => $rejection
                ])->render();

            } catch (Exception $e) {
                Log::error('Error rendering rejected booking email template: ' . $e->getMessage());
            }
        }

        if ($booking->status === 'cancelled') {
            try {
                $text = __('emails.guest_booking_confirmed_cancelled_text_1');
                $text = str_replace('[Guide Name]', $guideName, $text);
                $text = str_replace('[Date]', $formattedDate, $text);
                $text = str_replace('[Location]', $guiding->location, $text);

                $cancelledBookingEmail = view('mails.guest.cancelled_mail', [
                    'user' => $user,
                    'booking' => $booking,
                    'guiding' => $guiding,
                    'guide' => $guide,
                    'textNote' => $text,
                ])->render();
            } catch (Exception $e) {
                Log::error('Error rendering cancelled booking email template: ' . $e->getMessage());
            }
        }

        if ($booking->status === 'accepted') {
            try {
                $acceptedBookingEmail = view('mails.guest.accepted_mail', compact(
                    'user', 'guide', 'guiding', 'booking'
                ))->render();
            } catch (Exception $e) {
                Log::error('Error rendering accepted booking email template: ' . $e->getMessage());
            }

            try {
                $guestName = $booking->user->firstname ?? __('emails.guest_name');

                $guideName = $booking->guiding->user->firstname;
                $location = $booking->guiding->location;

                $bookingDate = $booking->getBookingDate();
                $eventDate = $bookingDate ? $bookingDate->format('F j, Y') : '';

                $tourReminderEmail = view('mails.guest.guest_tour_reminder')
                    ->with([
                        'guestName' => $guestName,
                        'guideName' => $guideName,
                        'location' => $location,
                        'date' => $eventDate
                    ])->render();
            } catch (Exception $e) {
                Log::error('Error rendering tour reminder email template: ' . $e->getMessage());
            }
            
            try {
                $reviewUrl = route('ratings.show', ['token' => $booking->token]);
                $userName = $user->firstname;
                $guideName = $guide->firstname;
                $location = $guiding->location;
                
                $guestReviewEmail = view('mails.guest.guest_review', compact(
                    'userName', 'guideName', 'location', 'reviewUrl'
                ))->render();
            } catch (Exception $e) {
                dd($e->getMessage());
                Log::error('Error rendering guest review email template: ' . $e->getMessage());
            }
        }
        
        // Initialize guide email templates as null
        $guideBookingRequestEmail = null;
        $guideExpiredBookingEmail = null;
        $guideAcceptedBookingEmail = null;
        $guideCancelledBookingEmail = null;
        $guideReminderEmail = null;
        $guideReminder12hrsEmail = null;
        $guideUpcomingTourEmail = null;
        $guideReviewConfirmationEmail = null;
        
        // Render guide booking request email
        try {
            $guideBookingRequestEmail = view('mails.guide.guide_booking_request', compact(
                'user', 'guide', 'guiding', 'booking'
            ))->render();
        } catch (Exception $e) {
            Log::error('Error rendering guide booking request email template: ' . $e->getMessage());
        }
        
        // Render guide expired booking email
        try {
            $guideExpiredBookingEmail = view('mails.guide.guide_expired_booking', compact(
                'user', 'guide', 'guiding', 'booking'
            ))->render();
        } catch (Exception $e) {
            Log::error('Error rendering guide expired booking email template: ' . $e->getMessage());
        }

        // Render guide cancelled booking email
        if ($booking->status === 'cancelled') {
            try {
                $guideCancelledBookingEmail = view('mails.guide.guide_booking_cancelled_mail', compact(
                    'user', 'guide', 'guiding', 'booking'
                ))->render();
            } catch (Exception $e) {
                Log::error('Error rendering guide cancelled booking email template: ' . $e->getMessage());
            }
        }

        // Render guide 24h reminder email (always available for preview)
        try {
            $guideReminderEmail = view('mails.guide.guide_reminder', compact(
                'user', 'guide', 'guiding', 'booking'
            ))->render();
        } catch (Exception $e) {
            Log::error('Error rendering guide reminder email template: ' . $e->getMessage());
        }
        
        // Render guide upcoming tour email if applicable
        if ($booking->status === 'accepted') {
            try {
                $guideAcceptedBookingEmail = view('mails.guide.guide_accepted_mail', compact(
                    'user', 'guide', 'guiding', 'booking'
                ))->render();
            } catch (Exception $e) {
                dd($e->getMessage());
                Log::error('Error rendering guide accepted booking email template: ' . $e->getMessage());
            }

            try {
                $guideUpcomingTourEmail = view('mails.guide.guide_upcoming_tour')
                    ->with([
                        'guide' => $guiding,
                        'booking' => $booking,
                    ])->render();
            } catch (Exception $e) {
                Log::error('Error rendering guide upcoming tour email template: ' . $e->getMessage());
            }
        }

        // Render guide 12hrs reminder email (always available for preview)
        try {
            $guideReminder12hrsEmail = view('mails.guide.guide_reminder_12hrs', compact(
                'user', 'guide', 'guiding', 'booking'
            ))->render();
        } catch (Exception $e) {
            Log::error('Error rendering guide 12hrs reminder email template: ' . $e->getMessage());
        }
        
        // Render guide review confirmation email
        try {            
            // Check if review exists, if not create a mock object for preview purposes
            $review = $booking->review;
            if (!$review) {
                $review = new stdClass();
                $review->grandtotal_score = 8.5;
                $review->guide_score = 9.0;
                $review->region_water_score = 8.0;
                $review->overall_score = 8.5;
                $review->comment = "This is a sample review comment for preview purposes.";
            }
            $guideReviewConfirmationEmail = view('mails.guide.review_confirmation_email')
                ->with([
                    'name' => $guide->firstname,
                    'guiding_name' => $guiding->title,
                    'score' => round($review->grandtotal_score, 1),
                    'comment' => $review->comment,
                    'guide_score' => round($review->guide_score, 1),
                    'region_water_score' => round($review->region_water_score, 1),
                    'overall_score' => round($review->overall_score, 1),
                ])->render();
        } catch (Exception $e) {
            Log::error('Error rendering guide review confirmation email template: ' . $e->getMessage());
        }
        
        return response()->json([
            // Guest emails
            'bookingRequestEmail' => $bookingRequestEmail,
            'expiredBookingEmail' => $expiredBookingEmail,
            'acceptedBookingEmail' => $acceptedBookingEmail,
            'rejectedBookingEmail' => $rejectedBookingEmail,
            'cancelledBookingEmail' => $cancelledBookingEmail,
            'tourReminderEmail' => $tourReminderEmail,
            'guestReviewEmail' => $guestReviewEmail,

            // Guide emails
            'guideBookingRequestEmail' => $guideBookingRequestEmail,
            'guideExpiredBookingEmail' => $guideExpiredBookingEmail,
            'guideAcceptedBookingEmail' => $guideAcceptedBookingEmail,
            'guideCancelledBookingEmail' => $guideCancelledBookingEmail,
            'guideReminderEmail' => $guideReminderEmail,
            'guideReminder12hrsEmail' => $guideReminder12hrsEmail,
            'guideUpcomingTourEmail' => $guideUpcomingTourEmail,
            'guideReviewConfirmationEmail' => $guideReviewConfirmationEmail
        ]);
    }

    public function searchGuidings(Request $request)
    {
        $perPage = (int) $request->input('per_page', 20);
        $perPage = max(5, min(50, $perPage));

        $page = max((int) $request->input('page', 1), 1);
        $term = trim((string) $request->input('q', ''));

        $query = Guiding::query()
            ->with('user')
            ->select(['id', 'title', 'location', 'user_id', 'thumbnail_path'])
            ->where('status', 1)
            ->orderBy('title');

        if ($term !== '') {
            $termLower = Str::lower($term);

            // If user types a pure number, prefer exact id match (fast path).
            if (ctype_digit($term)) {
                $query->where('id', (int) $term);
            } else {
                $query->where(function ($q) use ($termLower) {
                    $q->whereRaw('LOWER(title) LIKE ?', ["%{$termLower}%"])
                        ->orWhereRaw('LOWER(location) LIKE ?', ["%{$termLower}%"])
                        ->orWhereRaw('CAST(id AS CHAR) LIKE ?', ["%{$termLower}%"])
                        ->orWhereHas('user', function ($uq) use ($termLower) {
                            $uq->whereRaw('LOWER(firstname) LIKE ?', ["%{$termLower}%"])
                                ->orWhereRaw('LOWER(lastname) LIKE ?', ["%{$termLower}%"])
                                ->orWhereRaw("LOWER(CONCAT(firstname, ' ', lastname)) LIKE ?", ["%{$termLower}%"])
                                ->orWhereRaw("LOWER(CONCAT(lastname, ' ', firstname)) LIKE ?", ["%{$termLower}%"]);
                        });
                });
            }
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(function (Guiding $guiding) {
            $guideUser = $guiding->user;
            $thumbPath = trim((string) ($guiding->thumbnail_path ?? ''));

            $thumbnailUrl = null;
            if ($thumbPath !== '') {
                if (str_starts_with($thumbPath, 'http') || str_starts_with($thumbPath, '//')) {
                    $thumbnailUrl = $thumbPath;
                } else {
                    // Some records store just a filename (historical), others store a web path like "storage/..." or "images/..."
                    $thumbnailUrl = str_contains($thumbPath, '/')
                        ? asset(ltrim($thumbPath, '/'))
                        : asset('images/' . ltrim($thumbPath, '/'));
                }
            }

            return [
                'id' => $guiding->id,
                'title' => (string) $guiding->title,
                'location' => $guiding->location ? (string) $guiding->location : null,
                'guide_name' => $guideUser?->full_name,
                'thumbnail_url' => $thumbnailUrl ?: asset('images/placeholder_guide.jpg'),
            ];
        })->values();

        return response()->json([
            'data' => $items,
            'current_page' => $paginator->currentPage(),
            'next_page' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
            'total' => $paginator->total(),
        ]);
    }
}
