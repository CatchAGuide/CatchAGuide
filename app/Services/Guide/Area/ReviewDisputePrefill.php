<?php

namespace App\Services\Guide\Area;

use App\Models\ProductReport;
use App\Models\User;

/**
 * "Bewertung beanstanden" (Trello #1027): a guide disputes one of their reviews through the
 * Notice & Removal form. This fills the form for them: their contact details, the tour page
 * that shows the review, and a description naming the review. Only the guide's own reviews
 * are filled in; any other id leaves the form empty.
 */
class ReviewDisputePrefill
{
    public function __construct(private readonly GuideReviewService $reviews) {}

    /**
     * @return array<string, string|int>
     */
    public function for(?User $user, ?int $reviewId): array
    {
        if ($user === null || !$reviewId) {
            return [];
        }

        $review = $this->reviews->find($user, $reviewId);
        if ($review === null) {
            return [];
        }

        $guiding = $review->guiding;
        $prefill = [
            'name' => trim((string) $user->firstname.' '.(string) $user->lastname),
            'email' => (string) $user->email,
            'phone' => (string) ($user->phone ?? ''),
            'reason' => ProductReport::REASON_OTHER,
            'description' => __('notice-takedown.review_dispute_description', [
                'id' => $review->id,
                'guest' => $this->reviews->guestName($review),
                'date' => $review->created_at?->isoFormat('LL') ?? '',
                'tour' => (string) ($guiding?->title ?? ''),
            ]),
            'review_id' => (int) $review->id,
        ];

        if ($guiding !== null && filled($guiding->slug)) {
            $prefill['reported_url'] = $guiding->publicShowUrl();
            $prefill['source_type'] = ProductReport::SOURCE_GUIDING;
            $prefill['source_id'] = (int) $guiding->id;
        }

        return $prefill;
    }
}
