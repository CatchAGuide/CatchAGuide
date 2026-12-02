<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Presenters\Guide\GuideReviewPresenter;
use App\Services\Guide\Area\GuideReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/guide/reviews (spec 10): score summary and the reviews, 8 per page. Reading doesn't mark
 * anything as seen; the client calls POST /reviews/seen with the ids it showed (spec RV-04).
 */
class ReviewsController extends Controller
{
    public function __construct(
        private readonly GuideReviewService $reviews,
        private readonly GuideReviewPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $guide = $request->user();
        $page = $this->reviews->paginate($guide, (int) ($data['per_page'] ?? GuideReviewService::PER_PAGE));

        return response()->json([
            'data' => collect($page->items())->map(fn (Review $r) => $this->presenter->present($r))->values(),
            'meta' => [
                'summary' => $this->reviews->summary($guide),
                'unseen' => $this->reviews->unseenCount($guide),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function seen(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
        ]);
        $guide = $request->user();

        // Other guides' ids are ignored (the service only touches this guide's reviews).
        return response()->json([
            'marked' => $this->reviews->markSeen($guide, $data['ids']),
            'unseen' => $this->reviews->unseenCount($guide),
        ]);
    }
}
