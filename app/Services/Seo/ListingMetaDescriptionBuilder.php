<?php

namespace App\Services\Seo;

use App\Models\Guiding;
use Illuminate\Support\Str;

/**
 * Meta descriptions for product pages (tours, camps, trips).
 *
 * Search snippets and AI answers (Bing/Copilot, ChatGPT search) quote this text. A page used to
 * repeat its title here, or cut the guide's prose off mid-sentence, so neither said where the
 * offer is, what you catch or what it costs. Each description now leads with those facts and
 * fills the rest with the listing's own prose:
 *
 *   "Guided fishing tour in Limburg, Netherlands: Pike, Zander, Perch · 6 hours · up to 4 guests
 *    · from €88. We fish from a fully equipped boat …"
 */
final class ListingMetaDescriptionBuilder
{
    /** Google shows roughly this many characters on desktop before it truncates. */
    public const MAX_LENGTH = 155;

    /** Below this many characters left, prose would be a dangling fragment, so it's left out. */
    private const MIN_PROSE_ROOM = 30;

    private const MAX_SPECIES = 3;

    public function forTour(Guiding $guiding): string
    {
        // `location` is the guide's free text and often a full street address that already ends
        // in a country ("Av. 5 de Outubro, 8700-304 Olhão, Portugal"), so it's only the fallback.
        // `country` is stored in mixed languages ("Germany", "Deutschland"); translate() is the
        // cached lookup the camp page uses for the same field.
        $place = filled($guiding->city)
            ? $this->place([$guiding->city, translate((string) $guiding->country)])
            : trim((string) $guiding->location);

        $species = array_map(
            fn (array $target) => (string) $target['name'],
            $guiding->getTargetFishNames(),
        );

        $facts = [$this->species($species)];

        $duration = (int) $guiding->duration;
        if ($duration > 0) {
            $facts[] = trans_choice(
                $guiding->duration_type === 'multi_day'
                    ? 'global.listing_meta.days'
                    : 'global.listing_meta.hours',
                $duration,
            );
        }

        $maxGuests = (int) $guiding->max_guests;
        if ($maxGuests > 0) {
            $facts[] = trans_choice('global.listing_meta.max_guests', $maxGuests);
        }

        // Same "from" figure the page's price box shows; for group-priced tours it's the price
        // split across a full boat, so it isn't labelled "per person" here.
        $price = $guiding->getLowestPrice();
        if ($price > 0) {
            $facts[] = __('global.listing_meta.price_from', ['price' => $this->money($price)]);
        }

        return $this->compose(
            $place !== ''
                ? __('global.listing_meta.tour_lead', ['place' => $place])
                : (string) $guiding->title,
            $facts,
            $guiding->desc_tour_unique ?: ($guiding->desc_course_of_action ?: $guiding->description),
        );
    }

    /**
     * @param  array<string, mixed>  $camp  The camp page's view data (CampOfferController).
     */
    public function forCamp(array $camp): string
    {
        $place = $this->place([
            translate($camp['city'] ?? '') ?: ($camp['location'] ?? ''),
            translate($camp['country'] ?? ''),
        ]);

        $species = array_map(
            fn ($fish) => translated_catalog_label($fish),
            (array) ($camp['target_fish'] ?? []),
        );

        $facts = [$this->species($species)];

        $price = (float) ($camp['from_price'] ?? 0);
        if ($price > 0) {
            $facts[] = __('global.listing_meta.price_from', ['price' => $this->money($price)]);
        }

        return $this->compose(
            $place !== ''
                ? __('global.listing_meta.camp_lead', ['place' => $place])
                : (string) ($camp['title'] ?? ''),
            $facts,
            $camp['description']['camp_description'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>  $trip  The trip page's view model (TripOfferViewMapper).
     */
    public function forTrip(array $trip): string
    {
        $place = $this->place([
            ($trip['region'] ?? '') ?: (($trip['city'] ?? '') ?: ($trip['location'] ?? '')),
            $trip['country'] ?? '',
        ]);

        $facts = [$this->species((array) ($trip['target_species'] ?? []))];

        $days = (int) ($trip['duration']['days'] ?? 0);
        if ($days > 0) {
            $facts[] = trans_choice('global.listing_meta.days', $days);
        }

        $maxGuests = (int) ($trip['group_size']['max'] ?? 0);
        if ($maxGuests > 0) {
            $facts[] = trans_choice('global.listing_meta.max_guests', $maxGuests);
        }

        $price = (float) ($trip['price']['per_person'] ?? 0);
        if ($price > 0) {
            $facts[] = __('global.listing_meta.price_per_person', ['price' => $this->money($price)]);
        }

        return $this->compose(
            $place !== ''
                ? __('global.listing_meta.trip_lead', ['place' => $place])
                : (string) ($trip['title'] ?? ''),
            $facts,
            $trip['description']['full'] ?? null,
        );
    }

    /**
     * "{lead}: {fact} · {fact}. {prose}", cut at a word boundary to MAX_LENGTH.
     *
     * @param  list<string|null>  $facts
     */
    public function compose(string $lead, array $facts, ?string $prose = null): string
    {
        $lead = $this->plain($lead);
        $facts = array_values(array_filter(array_map(fn ($fact) => $this->plain((string) $fact), $facts)));

        $head = $lead;
        if ($facts !== []) {
            $head = ($head !== '' ? $head . ': ' : '') . implode(' · ', $facts);
        }
        if ($head !== '' && ! preg_match('/[.!?…]$/u', $head)) {
            $head .= '.';
        }

        $prose = $this->plain((string) $prose);
        $room = self::MAX_LENGTH - mb_strlen($head) - 1;
        if ($prose !== '' && ($head === '' || $room >= self::MIN_PROSE_ROOM)) {
            $head = trim($head . ' ' . $prose);
        }

        return $this->truncate($head);
    }

    /**
     * Some countries are stored as lowercase slugs ("spanien"); capitalise those, leave
     * "La Pobla de Massaluca" alone.
     *
     * @param  array<int, mixed>  $parts
     */
    private function place(array $parts): string
    {
        return listing_place_label(array_map(function ($part) {
            $part = trim((string) $part);

            return $part !== '' && $part === mb_strtolower($part, 'UTF-8')
                ? mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($part, 1, null, 'UTF-8')
                : $part;
        }, $parts));
    }

    /**
     * @param  array<int, mixed>  $names
     */
    private function species(array $names): ?string
    {
        $names = array_values(array_unique(array_filter(array_map(
            fn ($name) => trim((string) $name),
            $names,
        ))));

        return $names === [] ? null : implode(', ', array_slice($names, 0, self::MAX_SPECIES));
    }

    private function money(float|int $amount): string
    {
        return app()->getLocale() === 'de'
            ? number_format((float) $amount, 0, ',', '.')
            : number_format((float) $amount, 0, '.', ',');
    }

    private function plain(string $text): string
    {
        // Block-level tags become spaces so "</p><p>" doesn't glue two sentences together.
        $text = preg_replace('/<\s*(br|\/p|\/li|\/h[1-6]|\/div)[^>]*>/i', ' ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function truncate(string $text): string
    {
        if (mb_strlen($text) <= self::MAX_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::MAX_LENGTH - 1);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > self::MAX_LENGTH / 2) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, " \t,;:·-–") . '…';
    }
}
