<?php

namespace App\Services\Guide\Area;

use App\Models\Guiding;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Guide Area › Overview (spec 4): what needs the guide's attention now, assembled from the
 * other pages' services. Shared by the page and GET /api/guide/overview.
 */
class GuideOverviewService
{
    public const REQUESTS = 3;
    public const VOUCHERS = 2;
    public const UPCOMING = 5;
    public const TODOS = 3;

    public function __construct(
        private readonly GuideBookingService $bookings,
        private readonly GuideVoucherService $vouchers,
        private readonly GuideOptimizationService $optimization,
        private readonly GuideReviewService $reviews,
    ) {}

    /**
     * @return array{open_count: int, requests: Collection, vouchers: \Illuminate\Support\Collection,
     *     upcoming: Collection, score: array, top_todos: list<array>, live_tours: int, total_tours: int, latest_review: ?Review}
     */
    public function summary(User $guide): array
    {
        $score = $this->optimization->evaluate($guide);
        $tours = Guiding::query()->where('user_id', $guide->id)
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS live')
            ->toBase()->first();

        return [
            'open_count' => $this->bookings->openCount($guide),
            'requests' => $this->bookings->openRequests($guide, self::REQUESTS),
            'vouchers' => $this->vouchers->open($guide, self::VOUCHERS),
            'upcoming' => $this->bookings->upcoming($guide, self::UPCOMING),
            'score' => $score,
            'top_todos' => $this->optimization->openChecks($score, self::TODOS),
            'live_tours' => (int) ($tours->live ?? 0),
            'total_tours' => (int) ($tours->total ?? 0),
            'latest_review' => $this->reviews->latest($guide),
        ];
    }
}
