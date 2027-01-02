<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreManualTripBookingRequest;
use App\Models\EmailLog;
use App\Models\SalesDocument;
use App\Models\Trip;
use App\Models\TripBooking;
use App\Services\Booking\BookingStatusHistory;
use App\Services\Vacation\VacationReviewService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use App\Services\Backoffice\Lists\VacationRequestList;
use App\Support\Backoffice\AdminShell;

class TripBookingsController extends Controller
{
    public function index(BookingStatusHistory $history, Request $request, VacationRequestList $list)
    {
        if (AdminShell::isBackoffice()) {
            return view('backoffice.pages.bookings.requests', $list->trips($request) + ['kind' => 'trip']);
        }

        $bookingRequests = TripBooking::query()
            ->where('source_type', TripBooking::SOURCE_TRIP)
            ->with(['review', 'latestStatusChange.employee'])
            ->latest()
            ->get();

        $statusSummaries = $bookingRequests->mapWithKeys(fn (TripBooking $booking) => [$booking->id => $history->summary($booking)]);

        $offers = SalesDocument::forSources(SalesDocument::SOURCE_TRIP_REQUEST, $bookingRequests->modelKeys());

        return view('admin.pages.trip-bookings.index', compact('bookingRequests', 'offers', 'statusSummaries'));
    }

    public function showComment(TripBooking $tripBooking)
    {
        return response()->json([
            'id' => $tripBooking->id,
            'admin_comment' => $tripBooking->admin_comment,
        ]);
    }

    public function updateComment(Request $request, TripBooking $tripBooking)
    {
        $data = $request->validate([
            'admin_comment' => 'nullable|string',
        ]);

        $tripBooking->update([
            'admin_comment' => $data['admin_comment'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Comment saved.',
        ]);
    }

    public function updateStatus(Request $request, TripBooking $tripBooking, BookingStatusHistory $history)
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(TripBooking::statusOptions()))],
        ]);

        $history->change(
            $tripBooking,
            $validated['status'],
            $request->user('employees'),
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'status' => $tripBooking->status,
                'status_label' => $tripBooking->statusLabel(),
                'done_reason' => null,
                'status_summary' => $history->summary($tripBooking),
            ]);
        }

        return redirect()
            ->route('admin.trip-bookings.index')
            ->with('success', __('admin.flash.status_updated'));
    }

    public function storeManual(StoreManualTripBookingRequest $request, BookingStatusHistory $history)
    {
        $data = $request->validated();

        $trip = Trip::query()->findOrFail((int) $data['trip_id']);

        // Prevent accidental double-submit duplicates (client retries/double-click)
        $recentDuplicate = TripBooking::query()
            ->where('source_type', TripBooking::SOURCE_TRIP)
            ->where('source_id', $trip->id)
            ->where('preferred_date', $data['preferred_date'])
            ->where('number_of_persons', (int) $data['number_of_persons'])
            ->where('name', $data['name'])
            ->where('email', $data['email'] ?? null)
            ->where('phone_country_code', $data['phone_country_code'] ?? null)
            ->where('phone', $data['phone'] ?? null)
            ->where('message', $data['message'] ?? null)
            ->where('created_at', '>=', Carbon::now()->subSeconds(10))
            ->exists();

        if (!$recentDuplicate) {
            $booking = TripBooking::create([
                'source_type' => TripBooking::SOURCE_TRIP,
                'source_id' => $trip->id,
                'preferred_date' => $data['preferred_date'],
                'number_of_persons' => (int) $data['number_of_persons'],
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone_country_code' => $data['phone_country_code'] ?? null,
                'phone' => $data['phone'] ?? null,
                'message' => $data['message'] ?? null,
                'status' => $data['status'] ?? TripBooking::STATUS_NEW,
            ]);

            $history->created($booking, $request->user('employees'));
        }

        return redirect()
            ->route('admin.trip-bookings.index')
            ->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.trip_request')]));
    }

    public function searchTrips(Request $request)
    {
        $perPage = (int) $request->input('per_page', 20);
        $perPage = max(5, min(50, $perPage));

        $page = max((int) $request->input('page', 1), 1);
        $term = trim((string) $request->input('q', ''));

        $query = Trip::query()
            ->select(['id', 'title', 'location', 'thumbnail_path', 'city', 'region', 'country'])
            ->where('status', 'active')
            ->orderBy('title');

        if ($term !== '') {
            $termLower = Str::lower($term);

            if (ctype_digit($term)) {
                $query->where('id', (int) $term);
            } else {
                $query->where(function ($q) use ($termLower) {
                    $q->whereRaw('LOWER(title) LIKE ?', ["%{$termLower}%"])
                        ->orWhereRaw('LOWER(location) LIKE ?', ["%{$termLower}%"])
                        ->orWhereRaw('LOWER(city) LIKE ?', ["%{$termLower}%"])
                        ->orWhereRaw('LOWER(region) LIKE ?', ["%{$termLower}%"])
                        ->orWhereRaw('LOWER(country) LIKE ?', ["%{$termLower}%"])
                        ->orWhereRaw('CAST(id AS CHAR) LIKE ?', ["%{$termLower}%"]);
                });
            }
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(function (Trip $trip) {
            $thumbPath = trim((string) ($trip->thumbnail_path ?? ''));
            $thumbnailUrl = null;
            if ($thumbPath !== '') {
                if (str_starts_with($thumbPath, 'http') || str_starts_with($thumbPath, '//')) {
                    $thumbnailUrl = $thumbPath;
                } else {
                    $thumbnailUrl = asset(ltrim($thumbPath, '/'));
                }
            }

            $location = $trip->location ?: null;
            if (!$location) {
                $parts = array_filter([$trip->city ?? null, $trip->region ?? null, $trip->country ?? null]);
                $location = $parts ? implode(', ', $parts) : null;
            }

            return [
                'id' => $trip->id,
                'title' => (string) $trip->title,
                'location' => $location,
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

    public function sendReply(Request $request)
    {
        $validated = $request->validate([
            'trip_booking_id' => ['required', 'integer', 'exists:trip_bookings,id'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $booking = TripBooking::findOrFail($validated['trip_booking_id']);

        if (empty($booking->email)) {
            return redirect()
                ->route('admin.trip-bookings.index')
                ->with('error', __('admin.flash.no_recipient'));
        }

        try {
            Mail::send('emails.admin.contact-request-reply', ['body' => $validated['body']], function ($message) use ($booking, $validated) {
                $message->to($booking->email, $booking->name ?? null)
                    ->subject($validated['subject']);
            });
        } catch (Throwable $exception) {
            return redirect()
                ->route('admin.trip-bookings.index')
                ->with('error', __('admin.flash.reply_failed'));
        }

        EmailLog::create([
            'email' => $booking->email,
            'language' => app()->getLocale(),
            'subject' => $validated['subject'],
            'type' => 'trip_booking_reply',
            'status' => 1,
            'target' => 'trip_booking_' . $booking->id,
            'additional_info' => json_encode([
                'trip_booking_id' => $booking->id,
                'source_type' => $booking->source_type,
                'source_id' => $booking->source_id,
                'body_html' => $validated['body'],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return redirect()
            ->route('admin.trip-bookings.index')
            ->with('success', __('admin.flash.reply_sent', ['email' => e($booking->email)]));
    }

    public function sendReviewRequest(Request $request, TripBooking $tripBooking, VacationReviewService $reviews)
    {
        // Sent from Admin › Reviews › Open for review: go back there.
        $back = $request->input('return') === 'reviews'
            ? route('admin.vacation-reviews.index', ['tab' => 'open'])
            : route('admin.trip-bookings.index');

        try {
            $sent = $reviews->sendRequest($tripBooking);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->to($back)->with('error', __('admin.vacation_reviews.request_failed'));
        }

        if (! $sent) {
            return redirect()->to($back)->with('error', __('admin.vacation_reviews.request_not_sent'));
        }

        return redirect()
            ->to($back)
            ->with('success', __('admin.vacation_reviews.request_sent', ['email' => e($tripBooking->email)]));
    }

    public function statusHistory(TripBooking $tripBooking, BookingStatusHistory $history)
    {
        return response()->json([
            'success' => true,
            'items' => $history->timeline($tripBooking),
        ]);
    }

    public function emailHistory(TripBooking $tripBooking)
    {
        $logs = EmailLog::query()
            ->where('type', 'trip_booking_reply')
            ->where('target', 'trip_booking_' . $tripBooking->id)
            ->orderByDesc('created_at')
            ->get(['id', 'email', 'subject', 'created_at', 'additional_info']);

        $items = $logs->map(function (EmailLog $log) {
            $info = [];
            if (!empty($log->additional_info)) {
                $decoded = json_decode($log->additional_info, true);
                if (is_array($decoded)) {
                    $info = $decoded;
                }
            }
            return [
                'id' => $log->id,
                'email' => $log->email,
                'subject' => $log->subject,
                'created_at' => optional($log->created_at)->format('M j, Y g:i A'),
                'body_html' => $info['body_html'] ?? null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'items' => $items,
        ]);
    }
}

