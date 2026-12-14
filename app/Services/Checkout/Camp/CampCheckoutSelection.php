<?php

namespace App\Services\Checkout\Camp;

/**
 * What a guest picked in the camp checkout. Ids are only references: CampCheckoutPricing
 * ignores any id that isn't bookable at this camp.
 */
final class CampCheckoutSelection
{
    /**
     * @param  list<int>  $tourDays  Days of the stay for the tour (1 = arrival day). Empty = flexible (one day).
     */
    public function __construct(
        public readonly int $nights,
        public readonly int $persons,
        public readonly ?int $accommodationId = null,
        public readonly ?int $rentalBoatId = null,
        public readonly ?int $guidingId = null,
        public readonly ?int $specialOfferId = null,
        public readonly array $tourDays = [],
    ) {}

    /** How many tour days to charge: flexible (none picked) counts as one. */
    public function tourDayCount(): int
    {
        return $this->tourDays === [] ? 1 : count($this->tourDays);
    }
}
