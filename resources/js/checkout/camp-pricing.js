/**
 * Client-side mirror of App\Services\Checkout\Camp\CampCheckoutPricing (+ StayRate) for
 * instant estimates. It only works on server-provided prices; the server re-quotes on
 * submission, so these numbers are display-only.
 */
const round2 = (value) => Math.round(value * 100) / 100;
const sameId = (a, b) => String(a) === String(b);

export class StayRate {
    constructor({ daily = null, weekly = null } = {}) {
        this.daily = daily > 0 ? Number(daily) : null;
        this.weekly = weekly > 0 ? Number(weekly) : null;
    }

    /** Whole weeks at the weekly rate plus remaining nights, never above paying every night. */
    total(units) {
        const n = Math.max(0, units);
        if (this.daily === null) {
            return this.weekly === null ? 0 : round2(Math.ceil(n / 7) * this.weekly);
        }

        const allDaily = n * this.daily;
        if (this.weekly === null || n < 7) return round2(allDaily);

        return round2(Math.min(allDaily, Math.floor(n / 7) * this.weekly + (n % 7) * this.daily));
    }
}

export class CampPricing {
    /**
     * @param {{ accommodations: Array, boats: Array, tours: Array, specials: Array }} config
     */
    constructor({ accommodations = [], boats = [], tours = [], specials = [] } = {}) {
        this.accommodations = accommodations;
        this.boats = boats;
        this.tours = tours;
        this.specials = specials;
    }

    find(list, id) {
        return id === '' || id === null ? null : list.find((item) => sameId(item.id, id)) || null;
    }

    /** Tier for exactly that many guests, else the largest tier below, else the smallest. */
    accommodationRate(unit, persons) {
        const tiers = unit?.tiers || [];
        let match = tiers[0] || {};
        tiers.forEach((tier) => {
            if (tier.persons <= persons) match = tier;
        });

        return new StayRate(match);
    }

    tourPrice(tour, persons) {
        const counts = Object.keys(tour?.prices || {}).map(Number);
        if (!counts.length) return 0;

        return Number(tour.prices[Math.min(Math.max(1, persons), Math.max(...counts))] || 0);
    }

    /**
     * @returns {Array<{ key: string, type: string, name: string, quantity: number, unitPrice: ?number, amount: number, basis: string }>}
     */
    quote({ nights, persons, accommodationId, boatId, tourId, specialId, tourDayCount = 1, boatDayCount = 1 }) {
        const lines = [];
        const unit = this.find(this.accommodations, accommodationId);
        const boat = this.find(this.boats, boatId);
        const tour = this.find(this.tours, tourId);
        const special = this.find(this.specials, specialId);

        if (unit) {
            const rate = this.accommodationRate(unit, persons);
            // Mirrors AccommodationPriceUnit::guestFactor(): per-person-night units charge every guest.
            const factor = unit.unit === 'per_person_night' ? Math.max(1, persons) : 1;
            lines.push({ key: `a${unit.id}`, type: 'accommodation', name: unit.name, quantity: nights, unitPrice: rate.daily === null ? null : rate.daily * factor, amount: rate.total(nights) * factor, basis: 'nights' });
        }
        if (boat) {
            // Same model as tours: selected stay days (empty = flexible = 1 day).
            const days = Math.max(1, Number(boatDayCount) || 1);
            const rate = new StayRate(boat);
            lines.push({ key: `b${boat.id}`, type: 'boat', name: boat.name, quantity: days, unitPrice: rate.daily, amount: rate.total(days), basis: 'days' });
        }
        if (tour) {
            const dayTotal = this.tourPrice(tour, persons);
            const counts = Object.keys(tour?.prices || {}).map(Number);
            const guests = counts.length
                ? Math.min(Math.max(1, persons), Math.max(...counts))
                : Math.max(1, persons);
            const days = Math.max(1, Number(tourDayCount) || 1);

            // Several tour days: party day-total × days.
            if (days > 1) {
                lines.push({
                    key: `t${tour.id}`,
                    type: 'tour',
                    name: tour.name,
                    quantity: days,
                    unitPrice: dayTotal,
                    amount: round2(dayTotal * days),
                    basis: 'days',
                });
            } else if (tour.perPerson) {
                lines.push({
                    key: `t${tour.id}`,
                    type: 'tour',
                    name: tour.name,
                    quantity: guests,
                    unitPrice: guests > 0 ? round2(dayTotal / guests) : 0,
                    amount: dayTotal,
                    basis: 'persons',
                });
            } else {
                lines.push({ key: `t${tour.id}`, type: 'tour', name: tour.name, quantity: 1, unitPrice: dayTotal, amount: dayTotal, basis: 'days' });
            }
        }
        if (special) {
            // Special offers are listed as per-person packages on the camp page.
            const unitPrice = Number(special.price) || 0;
            const guests = Math.max(1, persons);
            lines.push({ key: `s${special.id}`, type: 'special', name: special.name, quantity: guests, unitPrice, amount: unitPrice * guests, basis: 'persons' });
        }

        return lines;
    }

    /**
     * Lowest bookable "from" price for a party size (mirrors CampCheckoutPricing::fromPriceForGuests).
     * @returns {{ amount: number, basis: 'night'|'package'|'tour', guests: number }|null}
     */
    fromPriceForGuests(persons) {
        const guests = Math.max(1, Math.min(20, persons));
        const candidates = [];

        (this.accommodations || []).forEach((unit) => {
            const rate = this.accommodationRate(unit, guests);
            const factor = unit.unit === 'per_person_night' ? guests : 1;
            const daily = rate.daily ?? (rate.weekly ? rate.weekly / 7 : null);
            if (daily !== null && daily * factor > 0) {
                candidates.push({ amount: round2(daily * factor), basis: 'night' });
            }
        });

        // Specials/tours only when there is no lodging price (same as PHP).
        if (!candidates.length) {
            (this.specials || []).forEach((special) => {
                const unitPrice = Number(special.price) || 0;
                if (unitPrice > 0) {
                    candidates.push({ amount: round2(unitPrice * guests), basis: 'package' });
                }
            });
        }

        if (!candidates.length) {
            (this.tours || []).forEach((tour) => {
                const price = this.tourPrice(tour, guests);
                if (price > 0) {
                    candidates.push({ amount: price, basis: 'tour' });
                }
            });
        }

        if (!candidates.length) return null;

        candidates.sort((a, b) => a.amount - b.amount);

        return { ...candidates[0], guests };
    }

    total(lines) {
        return round2(lines.reduce((sum, line) => sum + line.amount, 0));
    }
}
