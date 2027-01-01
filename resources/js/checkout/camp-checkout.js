/**
 * Camp checkout page (resources/views/pages/camp-checkout). Registers the `campCheckout`
 * Alpine component; Alpine itself ships with the Livewire bundle in the layout.
 *
 * Boot data comes from the JSON config rendered by CampCheckoutViewModel::clientConfig(), so no
 * server values are interpolated into this script. All dynamic text is rendered with x-text.
 */
import { CampPricing } from './camp-pricing';
import { MoneyFormatter } from './pricing';
import { CONTACT_FIELDS, ContactValidator } from './contact-validator';
import { BookingClient, CHECKOUT_FIELDS } from './booking-client';
import { choice, readConfig, trans } from './support';

const CONFIG_ELEMENT_ID = 'camp-checkout-config';
const RECAPTCHA_SELECTOR = '#checkout-recaptcha';
const ERROR_ORDER = ['date', 'nights', 'persons', 'accommodation', 'boat', 'boatDays', 'tour', 'tourDays', 'special', ...CONTACT_FIELDS, 'message', 'captcha'];

/** Server field → client error key (CampCheckoutRequest). */
const FIELD_MAP = {
    ...CHECKOUT_FIELDS,
    arrival_date: 'date',
    nights: 'nights',
    persons: 'persons',
    accommodation_id: 'accommodation',
    rental_boat_id: 'boat',
    boat_days: 'boatDays',
    guiding_id: 'tour',
    tour_days: 'tourDays',
    special_offer_id: 'special',
    message: 'message',
};

const idOrEmpty = (value) => (value === null || value === undefined ? '' : String(value));
const idOrNull = (value) => (value === '' ? null : Number(value));

function campCheckout() {
    const config = readConfig(CONFIG_ELEMENT_ID);
    const i18n = config.i18n || {};
    // Service objects stay outside Alpine's reactive state.
    const pricing = new CampPricing(config.pricing || {});
    const money = new MoneyFormatter(config.locale || 'de', config.currency || 'EUR');
    const validator = new ContactValidator(i18n.errors);
    const client = new BookingClient(config.submitUrl, FIELD_MAP);
    let submitAttempt = 0;

    return {
        options: config.pricing || { accommodations: [], boats: [], tours: [], specials: [] },
        arrivalDate: config.arrivalDate || '',
        nights: config.nights || 1,
        persons: config.persons || 1,
        maxNights: config.maxNights || 30,
        maxPersons: config.maxPersons || 20,
        accommodationId: idOrEmpty(config.accommodationId),
        boatId: '',
        selectedBoatDays: [],
        tourId: '',
        selectedTourDays: [],
        specialId: '',
        contact: { ...(config.contact || {}) },
        message: '',
        errors: {},
        formError: '',
        loading: false,

        // Stay
        get selectedUnit() {
            return pricing.find(pricing.accommodations, this.accommodationId);
        },

        get selectedBoat() {
            return pricing.find(pricing.boats, this.boatId);
        },

        get minNights() {
            return Math.max(1, this.selectedUnit?.minNights || 1);
        },

        get minNightsLabel() {
            return trans(i18n.minNights, { count: this.minNights });
        },

        openArrivalPicker() {
            const input = this.$refs.arrivalInput;
            if (typeof input?.showPicker !== 'function') {
                return;
            }

            try {
                input.showPicker();
            } catch (error) {
                // This phone already opened its picker from the tap.
            }
        },

        changeNights(delta) {
            this.nights = Math.max(this.minNights, Math.min(this.maxNights, this.nights + delta));
            this.clampActivityDays();
            this.clearError('nights');
        },

        changePersons(delta) {
            this.persons = Math.max(1, Math.min(this.maxPersons, this.persons + delta));
            this.clearError('persons');
        },

        clampActivityDays() {
            const withinStay = (days) => days
                .map(Number)
                .filter((day) => Number.isFinite(day) && day >= 1 && day <= this.nights)
                .sort((a, b) => a - b);

            this.selectedTourDays = withinStay(this.selectedTourDays);
            this.selectedBoatDays = withinStay(this.selectedBoatDays);
        },

        onAccommodationChange() {
            this.clearError('accommodation');
            if (this.nights < this.minNights) {
                this.nights = this.minNights;
                this.clampActivityDays();
                this.clearError('nights');
            }
        },

        onBoatChange() {
            this.clearError('boat');
            this.clearError('boatDays');
            if (this.boatId === '') {
                this.selectedBoatDays = [];
            }
        },

        onTourChange() {
            this.clearError('tour');
            this.clearError('tourDays');
            if (this.tourId === '') {
                this.selectedTourDays = [];
            }
        },

        toggleActivityDay(kind, day) {
            const value = Number(day);
            if (! Number.isFinite(value) || value < 1 || value > this.nights) {
                return;
            }

            const selectedKey = kind === 'boat' ? 'selectedBoatDays' : 'selectedTourDays';
            const otherKey = kind === 'boat' ? 'selectedTourDays' : 'selectedBoatDays';
            const errorKey = kind === 'boat' ? 'boatDays' : 'tourDays';

            // A day can't be both a tour day and a boat day.
            if (this[otherKey].includes(value)) {
                return;
            }

            if (this[selectedKey].includes(value)) {
                this[selectedKey] = this[selectedKey].filter((d) => d !== value);
            } else {
                this[selectedKey] = [...this[selectedKey], value].sort((a, b) => a - b);
            }
            this.clearError(errorKey);
            this.clearError(kind === 'boat' ? 'tourDays' : 'boatDays');
        },

        toggleTourDay(day) {
            this.toggleActivityDay('tour', day);
        },

        toggleBoatDay(day) {
            this.toggleActivityDay('boat', day);
        },

        isTourDaySelected(day) {
            return this.selectedTourDays.includes(Number(day));
        },

        isBoatDaySelected(day) {
            return this.selectedBoatDays.includes(Number(day));
        },

        get tourDayCount() {
            // No chips selected = flexible → still one tour day on the quote.
            return Math.max(1, this.selectedTourDays.length);
        },

        get boatDayCount() {
            return Math.max(1, this.selectedBoatDays.length);
        },

        formatStayDate(iso) {
            const date = new Date(`${iso}T12:00:00`);
            if (Number.isNaN(date.getTime())) return '';

            return date.toLocaleDateString(config.locale === 'de' ? 'de-DE' : 'en-GB', {
                day: 'numeric',
                month: 'short',
            });
        },

        get stayDayOptions() {
            const options = [];
            for (let day = 1; day <= this.nights; day += 1) {
                if (this.arrivalDate) {
                    const date = new Date(`${this.arrivalDate}T12:00:00`);
                    date.setDate(date.getDate() + (day - 1));
                    const iso = [
                        date.getFullYear(),
                        String(date.getMonth() + 1).padStart(2, '0'),
                        String(date.getDate()).padStart(2, '0'),
                    ].join('-');
                    options.push({
                        value: day,
                        label: trans(i18n.tourDayChipDated, { day, date: this.formatStayDate(iso) }),
                    });
                } else {
                    options.push({
                        value: day,
                        label: trans(i18n.tourDayChip, { day }),
                    });
                }
            }

            return options;
        },

        get tourDayOptions() {
            return this.stayDayOptions;
        },

        get boatDayOptions() {
            return this.stayDayOptions;
        },

        get overCapacity() {
            return Boolean(this.selectedUnit) && this.persons > this.selectedUnit.capacity;
        },

        get overCapacityLabel() {
            return trans(i18n.overCapacity, { cap: this.selectedUnit?.capacity ?? '' });
        },

        get boatOverCapacity() {
            return Boolean(this.selectedBoat) && this.persons > this.selectedBoat.capacity;
        },

        get boatOverCapacityLabel() {
            return trans(i18n.boatOverCapacity, { cap: this.selectedBoat?.capacity ?? '' });
        },

        get stayShort() {
            return `${choice(i18n.nightsCount, this.nights)} · ${choice(i18n.personsCount, this.persons)}`;
        },

        // Option labels (prices follow the party size)
        unitLabel(unit) {
            const rate = pricing.accommodationRate(unit, this.persons);
            const price = rate.daily ?? (rate.weekly ? rate.weekly / 7 : null);

            return price
                ? trans(i18n.unitOption, { name: unit.name, cap: unit.capacity, price: this.money(price) })
                : trans(i18n.optionOnRequest, { name: unit.name, cap: unit.capacity });
        },

        boatLabel(boat) {
            const price = boat.daily ?? (boat.weekly ? boat.weekly / 7 : null);

            return price
                ? trans(i18n.boatOption, { name: boat.name, cap: boat.capacity, price: this.money(price) })
                : trans(i18n.optionOnRequest, { name: boat.name, cap: boat.capacity });
        },

        tourLabel(tour) {
            const price = pricing.tourPrice(tour, this.persons);

            return price
                ? trans(i18n.tourOption, { name: tour.name, cap: tour.capacity, price: this.money(price) })
                : trans(i18n.optionOnRequest, { name: tour.name, cap: tour.capacity });
        },

        specialLabel(special) {
            return special.price
                ? trans(i18n.specialOption, { name: special.name, price: this.money(special.price) })
                : trans(i18n.specialOnRequest, { name: special.name });
        },

        // Estimate
        get quoteLines() {
            return pricing.quote({
                nights: this.nights,
                persons: this.persons,
                accommodationId: this.accommodationId,
                boatId: this.boatId,
                tourId: this.tourId,
                specialId: this.specialId,
                tourDayCount: this.tourId ? this.tourDayCount : 1,
                boatDayCount: this.boatId ? this.boatDayCount : 1,
            });
        },

        // Name on the left; quantity × unit rate sits under the amount in coral.
        lineParts(line) {
            if (line.type === 'tour') {
                return { name: trans(i18n.lineTour, { name: line.name }) };
            }

            return { name: line.name };
        },

        lineCalc(line) {
            const exact = line.unitPrice
                && line.quantity > 0
                && Math.abs(line.unitPrice * line.quantity - line.amount) < 0.01;
            if (! exact) {
                return '';
            }

            const basis = line.basis
                || (line.type === 'accommodation' ? 'nights' : (line.type === 'boat' ? 'days' : 'persons'));
            const count = basis === 'nights'
                ? choice(i18n.nightsCount, line.quantity)
                : (basis === 'days'
                    ? choice(i18n.daysCount, line.quantity)
                    : choice(i18n.personsCount, line.quantity));

            return trans(i18n.lineCalc, { count, price: this.money(line.unitPrice) });
        },

        get lines() {
            return this.quoteLines.map((line) => ({
                key: line.key,
                ...this.lineParts(line),
                calc: this.lineCalc(line),
                amount: line.amount > 0 ? this.money(line.amount) : i18n.onRequest,
            }));
        },

        get total() {
            return pricing.total(this.quoteLines);
        },

        get totalLabel() {
            return this.total > 0 ? trans(i18n.approx, { amount: this.money(this.total) }) : i18n.onRequest;
        },

        money(amount) {
            return money.format(amount);
        },

        // Validation + submission
        get hasErrors() {
            return Object.keys(this.errors).length > 0;
        },

        clearError(field) {
            if (!this.errors[field]) return;
            const { [field]: removed, ...rest } = this.errors;
            this.errors = rest;
        },

        recaptcha() {
            return typeof window.RecaptchaWidget === 'function' && document.querySelector(RECAPTCHA_SELECTOR)
                ? new window.RecaptchaWidget(RECAPTCHA_SELECTOR)
                : null;
        },

        validate(captcha) {
            const errors = validator.validate(this.contact);
            if (pricing.accommodations.length && !this.selectedUnit) errors.accommodation = i18n.errors?.accommodation;
            // Invisible widgets fetch their token on submit; only a checkbox must be solved first.
            if (captcha && !captcha.isInvisible?.() && !captcha.getResponse()) errors.captcha = i18n.errors?.captcha;

            this.errors = errors;

            return ERROR_ORDER.find((field) => errors[field]) || null;
        },

        // Mobile book bar covers the bottom of the viewport. A checkbox that still
        // sits under that bar (or further down the page) has to be scrolled up.
        captchaSitsBelow(target) {
            if (!window.matchMedia('(max-width: 1023px)').matches) {
                return false;
            }

            const dock = document.querySelector('.cc-dock');
            const limit = dock ? dock.getBoundingClientRect().top : window.innerHeight;

            return target.getBoundingClientRect().bottom > limit - 8;
        },

        scrollCaptchaIntoView(target) {
            const dock = document.querySelector('.cc-dock');
            const dockHeight = dock ? dock.getBoundingClientRect().height : 0;
            const rect = target.getBoundingClientRect();
            const room = window.innerHeight - dockHeight - 24;
            const top = rect.height > room
                ? window.scrollY + rect.top - 16
                : window.scrollY + rect.bottom - (window.innerHeight - dockHeight - 24);

            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        },

        revealError(field) {
            const target = this.$refs[`field_${field}`];
            if (!target) return;

            if (field === 'captcha' && this.captchaSitsBelow(target)) {
                this.scrollCaptchaIntoView(target);
            } else {
                // Keep the field clear of the sticky site nav and the mobile total bar.
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            const focusable = target.matches('input, select, textarea, button')
                ? target
                : target.querySelector('input, select, textarea, button');
            focusable?.focus({ preventScroll: true });
        },

        async captchaToken(captcha) {
            if (!captcha) return '';
            if (!captcha.isInvisible?.()) return captcha.getResponse();

            return captcha.execute();
        },

        payload(captchaToken) {
            return {
                arrival_date: this.arrivalDate || null,
                nights: this.nights,
                persons: this.persons,
                accommodation_id: idOrNull(this.accommodationId),
                rental_boat_id: idOrNull(this.boatId),
                boat_days: this.boatId ? this.selectedBoatDays : [],
                guiding_id: idOrNull(this.tourId),
                tour_days: this.tourId ? this.selectedTourDays : [],
                special_offer_id: idOrNull(this.specialId),
                first_name: this.contact.firstName,
                last_name: this.contact.lastName,
                email: this.contact.email,
                country_code: this.contact.countryCode,
                phone: this.contact.phone,
                message: this.message,
                'g-recaptcha-response': captchaToken,
            };
        },

        async submit() {
            if (this.loading) return;

            this.formError = '';
            const captcha = this.recaptcha();
            const firstInvalid = this.validate(captcha);
            if (firstInvalid) {
                this.$nextTick(() => this.revealError(firstInvalid));
                return;
            }

            const attempt = ++submitAttempt;
            const captchaToken = await this.captchaToken(captcha);
            if (attempt !== submitAttempt || this.loading) return; // superseded by a newer click
            if (captcha && !captchaToken) {
                this.errors = { captcha: i18n.errors?.captcha };
                this.$nextTick(() => this.revealError('captcha'));
                return;
            }

            this.loading = true;
            const result = await client.submit(this.payload(captchaToken));

            if (result.ok) {
                window.location.assign(result.redirectUrl);
                return;
            }

            this.loading = false;
            this.errors = result.fieldErrors;

            if (result.status === 429) {
                this.formError = result.retryAfter > 0
                    ? `${i18n.errors?.tooManyRequests} (${result.retryAfter}s)`
                    : i18n.errors?.tooManyRequests;
            } else if (result.message || result.status !== 422) {
                this.formError = result.message || i18n.errors?.unexpected;
            }

            // Only a request that reached validation consumed the captcha token.
            if (result.status === 422) {
                captcha?.reset();
            }

            const firstServerError = ERROR_ORDER.find((field) => this.errors[field]);
            this.$nextTick(() => (firstServerError ? this.revealError(firstServerError) : this.revealError('submit')));
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('campCheckout', campCheckout);
});
