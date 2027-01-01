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
     * @param  list<int>  $boatDays  Days of the stay for the rental boat. Empty = flexible (one day).
     */
    public function __construct(
        public readonly int $nights,
        public readonly int $persons,
        public readonly ?int $accommodationId = null,
        public readonly ?int $rentalBoatId = null,
        public readonly ?int $guidingId = null,
        public readonly ?int $specialOfferId = null,
        public readonly array $tourDays = [],
        public readonly array $boatDays = [],
    ) {}

    /** How many tour days to charge: flexible (none picked) counts as one. */
    public function tourDayCount(): int
    {
        return $this->tourDays === [] ? 1 : count($this->tourDays);
    }

    /** How many boat days to charge: flexible (none picked) counts as one. */
    public function boatDayCount(): int
    {
        return $this->boatDays === [] ? 1 : count($this->boatDays);
    }

    /**
     * Days claimed by both a tour and a boat (must be empty).
     *
     * @return list<int>
     */
    public function overlappingActivityDays(): array
    {
        if ($this->tourDays === [] || $this->boatDays === []) {
            return [];
        }

        $overlap = array_values(array_intersect($this->tourDays, $this->boatDays));
        sort($overlap);

        return $overlap;
    }
}
