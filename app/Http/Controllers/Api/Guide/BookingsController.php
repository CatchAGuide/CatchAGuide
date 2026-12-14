<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Http\Requests\Guide\DeclineBookingRequest;
use App\Http\Requests\RejectionRequest;
use App\Models\Booking;
use App\Presenters\Booking\GuideBookingPresenter;
use App\Services\Guide\Area\GuideBookingActionException;
use App\Services\Guide\Area\GuideBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * /api/guide/bookings: the guide's tour bookings with the spec's filters and the three guide
 * actions (spec 5.4). Same service as the Bookings page. A refused action answers
 * {message, reason, data}: 409 day_taken, 410 expired, 422 otherwise (spec 5.6). `data` is the
 * card as it is now, so the client can redraw it ("Day no longer available", "Expired").
 */
class BookingsController extends Controller
{
    public function __construct(
        private readonly GuideBookingService $bookings,
        private readonly GuideBookingPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(GuideBookingService::FILTERS)],
            'tour_id' => ['nullable', 'integer', 'min:1'],
            'period' => ['nullable', Rule::in(GuideBookingService::PERIODS)],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $guide = $request->user();
        $filters = [
            'status' => $data['status'] ?? GuideBookingService::FILTER_ALL,
            'tour' => (int) ($data['tour_id'] ?? 0),
            'period' => $data['period'] ?? GuideBookingService::PERIOD_ALL,
            'search' => (string) ($data['q'] ?? ''),
        ];

        $page = $this->bookings->paginate($guide, $filters, (int) ($data['per_page'] ?? GuideBookingService::PER_PAGE));

        return response()->json([
            'data' => collect($page->items())->map(fn (Booking $b) => $this->presenter->present($b))->values(),
            'meta' => [
                'counts' => $this->bookings->counts($guide, $filters),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, int $booking): JsonResponse
    {
        return response()->json(['data' => $this->presenter->present($this->own($request, $booking))]);
    }

    public function accept(Request $request, int $booking): JsonResponse
    {
        $own = $this->own($request, $booking);

        try {
            $this->bookings->accept($own);
        } catch (GuideBookingActionException $e) {
            return $this->refused($request, $e, $booking);
        }

        return $this->done($request, $booking, __('guide_area.bookings.accepted'));
    }

    public function decline(DeclineBookingRequest $request, int $booking): JsonResponse
    {
        $own = $this->own($request, $booking);
        $dates = $request->dates();

        if (RejectionRequest::unavailableDates($own, $dates) !== []) {
            return response()->json([
                'message' => __('checkout.reject.errors.date_unavailable'),
                'errors' => ['alternative_dates' => [__('checkout.reject.errors.date_unavailable')]],
            ], 422);
        }

        try {
            $this->bookings->decline($own, trim((string) $request->validated('message')), $dates);
        } catch (GuideBookingActionException $e) {
            return $this->refused($request, $e, $booking);
        }

        return $this->done($request, $booking, __('guide_area.bookings.declined'));
    }

    public function cancel(Request $request, int $booking): JsonResponse
    {
        $own = $this->own($request, $booking);
        $data = $request->validate(['reason' => ['required', Rule::in(GuideBookingService::CANCEL_REASONS)]], [
            'reason.required' => __('guide_area.bookings.cancel_reason_required'),
        ]);

        try {
            $this->bookings->cancel($own, $data['reason']);
        } catch (GuideBookingActionException $e) {
            return $this->refused($request, $e, $booking);
        }

        return $this->done($request, $booking, __('guide_area.bookings.cancelled'));
    }

    /** Only the guide's own bookings; any other id is a 404 (spec: check on every ID). */
    private function own(Request $request, int $id): Booking
    {
        $booking = $this->bookings->find($request->user(), $id);
        abort_if($booking === null, 404);

        return $booking;
    }

    private function done(Request $request, int $id, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'data' => $this->presenter->present($this->own($request, $id))]);
    }

    private function refused(Request $request, GuideBookingActionException $e, int $id): JsonResponse
    {
        return response()->json([
            'message' => $e->getMessage(),
            'reason' => $e->reason,
            'data' => $this->presenter->present($this->own($request, $id)),
        ], $e->httpStatus());
    }
}
