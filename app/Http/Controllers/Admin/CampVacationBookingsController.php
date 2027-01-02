<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreManualCampVacationBookingRequest;
use App\Models\Camp;
use App\Models\CampVacationBooking;
use App\Models\EmailLog;
use App\Models\SalesDocument;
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

class CampVacationBookingsController extends Controller
{
    public function index(BookingStatusHistory $history, Request $request, VacationRequestList $list)
    {
        if (AdminShell::isBackoffice()) {
            return view('backoffice.pages.bookings.requests', $list->camps($request) + ['kind' => 'camp']);
        }

        $bookingRequests = CampVacationBooking::query()
            ->whereIn('source_type', [CampVacationBooking::SOURCE_CAMP, CampVacationBooking::SOURCE_VACATION])
            ->with(['review', 'latestStatusChange.employee'])
            ->latest()
            ->get();

        $statusSummaries = $bookingRequests->mapWithKeys(fn (CampVacationBooking $booking) => [$booking->id => $history->summary($booking)]);

        $offers = SalesDocument::forSources(SalesDocument::SOURCE_CAMP_REQUEST, $bookingRequests->modelKeys());

        return view('admin.pages.camp-vacation-bookings.index', compact('bookingRequests', 'offers', 'statusSummaries'));
    }

    public function showComment(CampVacationBooking $campVacationBooking)
    {
        return response()->json([
            'id' => $campVacationBooking->id,
            'admin_comment' => $campVacationBooking->admin_comment,
        ]);
    }

    public function updateComment(Request $request, CampVacationBooking $campVacationBooking)
    {
        $validated = $request->validate([
            'admin_comment' => ['nullable', 'string'],
        ]);

        $campVacationBooking->update([
            'admin_comment' => $validated['admin_comment'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Comment saved.',
        ]);
    }

    public function updateStatus(Request $request, CampVacationBooking $campVacationBooking, BookingStatusHistory $history)
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(CampVacationBooking::statusOptions()))],
        ]);

        $history->change(
            $campVacationBooking,
            $validated['status'],
            $request->user('employees'),
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'status' => $campVacationBooking->status,
                'status_label' => $campVacationBooking->statusLabel(),
                'done_reason' => null,
                'status_summary' => $history->summary($campVacationBooking),
            ]);
        }

        return redirect()
            ->route('admin.camp-vacation-bookings.index')
            ->with('success', __('admin.flash.status_updated'));
    }

    public function storeManual(StoreManualCampVacationBookingRequest $request, BookingStatusHistory $history)
    {
        $data = $request->validated();

        $sourceType = strtolower((string) $data['source_type']);
        $sourceId = (int) $data['source_id'];

        // Camp-only manual creation (vacations excluded)
        Camp::query()->where('status', 'active')->findOrFail($sourceId);

        // Prevent accidental double-submit duplicates (client retries/double-click)
        $recentDuplicate = CampVacationBooking::query()
            ->where('source_type', CampVacationBooking::SOURCE_CAMP)
            ->where('source_id', $sourceId)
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
            $booking = CampVacationBooking::create([
                'source_type' => CampVacationBooking::SOURCE_CAMP,
                'source_id' => $sourceId,
                'preferred_date' => $data['preferred_date'],
                'number_of_persons' => (int) $data['number_of_persons'],
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone_country_code' => $data['phone_country_code'] ?? null,
                'phone' => $data['phone'] ?? null,
                'message' => $data['message'] ?? null,
                'status' => $data['status'] ?? CampVacationBooking::STATUS_NEW,
            ]);

            $history->created($booking, $request->user('employees'));
        }

        return redirect()
            ->route('admin.camp-vacation-bookings.index')
            ->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.camp_request')]));
    }

    public function searchSources(Request $request)
    {
        $perPage = (int) $request->input('per_page', 20);
        $perPage = max(5, min(50, $perPage));

        $page = max((int) $request->input('page', 1), 1);
        $term = trim((string) $request->input('q', ''));

        $campQuery = Camp::query()
            ->select(['id', 'title', 'location', 'thumbnail_path', 'city', 'region', 'country'])
            ->selectRaw("'camp' as type")
            ->where('status', 'active');

        if ($term !== '') {
            $termLower = Str::lower($term);

            $applyTerm = function ($q) use ($termLower, $term) {
                if (ctype_digit($term)) {
                    $q->where('id', (int) $term);
                } else {
                    $q->where(function ($sq) use ($termLower) {
                        $sq->whereRaw('LOWER(title) LIKE ?', ["%{$termLower}%"])
                            ->orWhereRaw('LOWER(location) LIKE ?', ["%{$termLower}%"])
                            ->orWhereRaw('LOWER(city) LIKE ?', ["%{$termLower}%"])
                            ->orWhereRaw('LOWER(region) LIKE ?', ["%{$termLower}%"])
                            ->orWhereRaw('LOWER(country) LIKE ?', ["%{$termLower}%"])
                            ->orWhereRaw('CAST(id AS CHAR) LIKE ?', ["%{$termLower}%"]);
                    });
                }
            };

            $applyTerm($campQuery);
        }

        $paginator = $campQuery->orderBy('title')->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(function (Camp $camp) {
            $thumbPath = trim((string) ($camp->thumbnail_path ?? ''));
            $thumb = null;
            if ($thumbPath !== '') {
                $thumb = str_starts_with($thumbPath, 'http') || str_starts_with($thumbPath, '//')
                    ? $thumbPath
                    : asset(ltrim($thumbPath, '/'));
            }

            $location = $camp->location ?? null;
            if (!$location) {
                $parts = array_filter([$camp->city ?? null, $camp->region ?? null, $camp->country ?? null]);
                $location = $parts ? implode(', ', $parts) : null;
            }

            return [
                'type' => 'camp',
                'id' => $camp->id,
                'title' => (string) ($camp->title ?? ('#' . $camp->id)),
                'location' => $location ? (string) $location : null,
                'thumbnail_url' => $thumb ?: asset('images/placeholder_guide.jpg'),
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
            'camp_vacation_booking_id' => ['required', 'integer', 'exists:camp_vacation_bookings,id'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $booking = CampVacationBooking::findOrFail($validated['camp_vacation_booking_id']);

        if (empty($booking->email)) {
            return redirect()
                ->route('admin.camp-vacation-bookings.index')
                ->with('error', __('admin.flash.no_recipient'));
        }

        try {
            Mail::send('emails.admin.contact-request-reply', ['body' => $validated['body']], function ($message) use ($booking, $validated) {
                $message->to($booking->email, $booking->name ?? null)
                    ->subject($validated['subject']);
            });
        } catch (Throwable $exception) {
            return redirect()
                ->route('admin.camp-vacation-bookings.index')
                ->with('error', __('admin.flash.reply_failed'));
        }

        EmailLog::create([
            'email' => $booking->email,
            'language' => app()->getLocale(),
            'subject' => $validated['subject'],
            'type' => 'camp_vacation_booking_reply',
            'status' => 1,
            'target' => 'camp_vacation_booking_' . $booking->id,
            'additional_info' => json_encode([
                'camp_vacation_booking_id' => $booking->id,
                'source_type' => $booking->source_type,
                'source_id' => $booking->source_id,
                'body_html' => $validated['body'],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return redirect()
            ->route('admin.camp-vacation-bookings.index')
            ->with('success', __('admin.flash.reply_sent', ['email' => e($booking->email)]));
    }

    public function sendReviewRequest(Request $request, CampVacationBooking $campVacationBooking, VacationReviewService $reviews)
    {
        // Sent from Admin › Reviews › Open for review: go back there.
        $back = $request->input('return') === 'reviews'
            ? route('admin.vacation-reviews.index', ['tab' => 'open'])
            : route('admin.camp-vacation-bookings.index');

        try {
            $sent = $reviews->sendRequest($campVacationBooking);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->to($back)->with('error', __('admin.vacation_reviews.request_failed'));
        }

        if (! $sent) {
            return redirect()->to($back)->with('error', __('admin.vacation_reviews.request_not_sent'));
        }

        return redirect()
            ->to($back)
            ->with('success', __('admin.vacation_reviews.request_sent', ['email' => e($campVacationBooking->email)]));
    }

    public function statusHistory(CampVacationBooking $campVacationBooking, BookingStatusHistory $history)
    {
        return response()->json([
            'success' => true,
            'items' => $history->timeline($campVacationBooking),
        ]);
    }

    public function emailHistory(CampVacationBooking $campVacationBooking)
    {
        $logs = EmailLog::query()
            ->where('type', 'camp_vacation_booking_reply')
            ->where('target', 'camp_vacation_booking_' . $campVacationBooking->id)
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

