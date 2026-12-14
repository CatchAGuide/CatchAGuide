<?php

namespace App\Presenters\Guide;

use App\Models\Review;
use App\Services\Guide\Area\GuideReviewService;

/**
 * One review as the guide sees it (Guide Area › Reviews, Overview "Latest review" and
 * /api/guide/reviews). Guest name is first name + last initial.
 */
class GuideReviewPresenter
{
    public function __construct(private readonly GuideReviewService $reviews) {}

    /** @return array<string, mixed> */
    public function present(Review $review): array
    {
        $guest = $this->reviews->guestName($review);

        return [
            'id' => (int) $review->id,
            'guest' => $guest,
            'initial' => mb_strtoupper(mb_substr($guest, 0, 1)),
            'tour' => (string) ($review->guiding?->title ?? ''),
            'created_at' => $review->created_at?->toIso8601String(),
            'overall' => (float) $review->overall_score,
            'guide' => (float) $review->guide_score,
            'region' => (float) $review->region_water_score,
            'comment' => trim((string) $review->comment),
            'is_automatic' => (bool) $review->is_automatic,
            'is_new' => $review->seen_by_guide_at === null,
            // "Bewertung beanstanden": Notice & Takedown form, prefilled for this review.
            'dispute_url' => route('law.notice-and-takedown', ['review' => $review->id]),
            // Display strings in the current locale (page only).
            'date' => $review->created_at?->translatedFormat('M j, Y'),
            'date_short' => $review->created_at?->translatedFormat('M j'),
        ];
    }
}
