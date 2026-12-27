<?php

namespace App\Traits;

use App\Models\VacationReview;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Review request + review for a camp or trip booking (CampVacationBooking, TripBooking).
 * The using model provides `email` and HasCrmStatus.
 */
trait HasVacationReview
{
    public function initializeHasVacationReview(): void
    {
        $this->mergeCasts(['review_requested_at' => 'datetime']);
        $this->makeHidden('review_token');
    }

    public function review(): MorphOne
    {
        return $this->morphOne(VacationReview::class, 'reviewable');
    }

    /**
     * An admin can ask for a review once the guest booked (Booked, Completed or Closed)
     * and the guest has an email address, until the guest has reviewed.
     */
    public function canRequestReview(): bool
    {
        return $this->isWon()
            && ! empty($this->email)
            && $this->review === null;
    }
}
