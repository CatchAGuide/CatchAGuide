<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\VoucherOrder;
use App\Presenters\Booking\GuideBookingPresenter;
use App\Presenters\Guide\GuideReviewPresenter;
use App\Presenters\Voucher\GuideVoucherOrderPresenter;
use App\Services\Guide\Area\GuideOptimizationService;
use App\Services\Guide\Area\GuideOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/guide/overview and GET /api/guide/optimization (spec 4.3, 2.7): one payload for
 * the Overview page, and the optimization score with every check (the To-dos page).
 */
class OverviewController extends Controller
{
    public function overview(
        Request $request,
        GuideOverviewService $overview,
        GuideBookingPresenter $bookings,
        GuideVoucherOrderPresenter $vouchers,
        GuideReviewPresenter $reviews,
    ): JsonResponse {
        $data = $overview->summary($request->user());

        return response()->json(['data' => [
            'open_count' => $data['open_count'],
            'requests' => $data['requests']->map(fn (Booking $b) => $bookings->present($b))->values(),
            'vouchers' => $data['vouchers']->map(fn (VoucherOrder $o) => $vouchers->present($o))->values(),
            'upcoming' => $data['upcoming']->map(fn (Booking $b) => $bookings->present($b))->values(),
            'optimization' => [
                'score' => $data['score']['score'],
                'open' => $data['score']['open'],
                'top_todos' => $data['top_todos'],
            ],
            'tours' => ['live' => $data['live_tours'], 'total' => $data['total_tours']],
            'latest_review' => $data['latest_review'] ? $reviews->present($data['latest_review']) : null,
        ]]);
    }

    public function optimization(Request $request, GuideOptimizationService $optimization): JsonResponse
    {
        $result = $optimization->evaluate($request->user());

        return response()->json(['data' => $result + ['open_checks' => $optimization->openChecks($result)]]);
    }
}
