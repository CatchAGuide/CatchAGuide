<?php

namespace App\Services\Guide\BookingTerms;

use App\Enums\BookingTermsMode;
use App\Models\GuideBookingTerms;
use App\Models\User;
use App\Rules\Iban;
use App\Rules\PaypalAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Loads, validates and saves Guide Area › Booking terms (Trello #1024): payment terms, payment
 * methods for guests (moved here from the guide profile, same users columns) and cancellation
 * terms, all in one save. A card switched back to the Catch A Guide standard keeps the guide's
 * own values stored, so switching to "My own terms" again brings them back.
 */
class BookingTermsFormService
{
    public function __construct(private readonly BookingTermsResolver $resolver) {}

    /**
     * Form state. Own values not set yet are prefilled with the standard (spec 3.2 / 5.3).
     *
     * @return array<string, mixed>
     */
    public function state(User $guide): array
    {
        $guide->loadMissing(['bookingTerms', 'cancellationTiers']);
        $terms = $guide->bookingTerms;
        $standard = $this->resolver->standard();

        $tiers = $guide->cancellationTiers->count() >= 2
            ? $guide->cancellationTiers->map(fn ($tier) => ['more_than_days_before' => $tier->more_than_days_before, 'retain_percent' => $tier->retain_percent])->all()
            : $standard['cancellation_tiers'];
        $last = array_pop($tiers);
        $hasStructuredBank = filled($guide->banktransfer_iban);

        return [
            'paymentMode' => ($terms?->payment_terms_mode ?? BookingTermsMode::Standard)->value,
            'depositPercent' => (string) ($terms?->deposit_percent ?? $standard['deposit_percent']),
            'depositDueDays' => (string) ($terms?->deposit_due_days_after_confirmation ?? $standard['deposit_due_days_after_confirmation']),
            'balanceDueDays' => (string) ($terms?->balance_due_days_before_tour ?? $standard['balance_due_days_before_tour']),

            'cancellationMode' => ($terms?->cancellation_terms_mode ?? BookingTermsMode::Standard)->value,
            'tiers' => array_values(array_map(fn (array $tier) => [
                'days' => (string) $tier['more_than_days_before'],
                'retain' => (string) $tier['retain_percent'],
            ], $tiers)),
            'lastRetain' => (string) $last['retain_percent'],

            'barAllowed' => (bool) $guide->bar_allowed,
            'bankAllowed' => (bool) $guide->banktransfer_allowed,
            'paypalAllowed' => (bool) $guide->paypal_allowed,
            'bankHolder' => (string) ($guide->banktransfer_holder ?? trim($guide->firstname.' '.$guide->lastname)),
            'bankIban' => $hasStructuredBank ? Iban::format($guide->banktransfer_iban) : $this->ibanFromText($guide->banktransferdetails),
            'bankBic' => (string) ($guide->banktransfer_bic ?? ''),
            'paypalDetails' => (string) ($guide->paypaldetails ?? ''),
            // Old free text, shown once as a hint until structured fields are saved.
            'legacyBankDetails' => $hasStructuredBank ? '' : (string) ($guide->banktransferdetails ?? ''),
        ];
    }

    /**
     * Field rules. Own values are only checked while their card is on "My own terms"; on the
     * standard they are neither checked nor saved.
     *
     * @param  array<string, mixed>  $input  the component state
     * @return array<string, mixed>
     */
    public function rules(array $input): array
    {
        $options = (array) config('booking_terms.options', []);
        $customPayment = ($input['paymentMode'] ?? null) === BookingTermsMode::Custom->value;
        $customCancellation = ($input['cancellationMode'] ?? null) === BookingTermsMode::Custom->value;
        $maxSteps = (int) config('booking_terms.tiers_max', 4) - 1;
        $minSteps = (int) config('booking_terms.tiers_min', 2) - 1;

        $rules = [
            'paymentMode' => ['required', Rule::enum(BookingTermsMode::class)],
            'cancellationMode' => ['required', Rule::enum(BookingTermsMode::class)],

            'barAllowed' => ['boolean'],
            'bankAllowed' => ['boolean'],
            'paypalAllowed' => ['boolean'],
            'bankHolder' => ['required_if:bankAllowed,true', 'nullable', 'string', 'max:120'],
            'bankIban' => ['required_if:bankAllowed,true', 'nullable', 'string', 'max:42', new Iban],
            'bankBic' => ['nullable', 'string', 'regex:/^[A-Za-z]{6}[A-Za-z0-9]{2}([A-Za-z0-9]{3})?$/'],
            'paypalDetails' => array_merge(
                ['required_if:paypalAllowed,true', 'nullable', 'string', 'max:255'],
                ! empty($input['paypalAllowed']) ? [new PaypalAddress] : [],
            ),
        ];

        if ($customPayment) {
            $rules += [
                'depositPercent' => ['required', 'integer', Rule::in($options['deposit_percent'] ?? [])],
                'depositDueDays' => ['required', 'integer', Rule::in($options['deposit_due_days_after_confirmation'] ?? [])],
                'balanceDueDays' => ['required', 'integer', Rule::in($options['balance_due_days_before_tour'] ?? [])],
            ];
        }

        if ($customCancellation) {
            $rules += [
                'tiers' => ['required', 'array', 'min:'.$minSteps, 'max:'.$maxSteps],
                'tiers.*.days' => ['required', 'integer', 'min:1', 'max:'.(int) config('booking_terms.max_days_before', 365)],
                'tiers.*.retain' => ['required', 'integer', Rule::in($options['retain_percent'] ?? [])],
                'lastRetain' => ['required', 'integer', Rule::in($options['retain_percent'] ?? [])],
            ];
        }

        return $rules;
    }

    /**
     * Checks across fields that the per-field rules can't express. Run after rules() passed.
     *
     * @param  array<string, mixed>  $data  validated data
     * @return array<string, string> field => message
     */
    public function crossFieldErrors(array $data): array
    {
        $errors = [];

        if (empty($data['barAllowed']) && empty($data['bankAllowed']) && empty($data['paypalAllowed'])) {
            $errors['paymentMethods'] = __('guide_area.validation.payment_method_required');
        }

        if (($data['cancellationMode'] ?? null) !== BookingTermsMode::Custom->value) {
            return $errors;
        }

        $tiers = array_values((array) $data['tiers']);
        foreach ($tiers as $i => $tier) {
            if ($i === 0) {
                continue;
            }
            // Day values strictly decrease from top to bottom (P0).
            if ((int) $tier['days'] >= (int) $tiers[$i - 1]['days']) {
                $errors["tiers.$i.days"] = __('guide_area.booking_terms.validation.days_order', ['days' => (int) $tiers[$i - 1]['days']]);
            }
            // A later cancellation is never cheaper than an earlier one (P1).
            if ((int) $tier['retain'] < (int) $tiers[$i - 1]['retain']) {
                $errors["tiers.$i.retain"] = __('guide_area.booking_terms.validation.retain_order');
            }
        }
        if ($tiers !== [] && (int) $data['lastRetain'] < (int) end($tiers)['retain']) {
            $errors['lastRetain'] = __('guide_area.booking_terms.validation.retain_order');
        }

        return $errors;
    }

    /** @param  array<string, mixed>  $data  validated data, crossFieldErrors() empty */
    public function save(User $guide, array $data): void
    {
        DB::transaction(function () use ($guide, $data) {
            $terms = $guide->bookingTerms ?? new GuideBookingTerms(['user_id' => $guide->id]);
            $terms->payment_terms_mode = BookingTermsMode::from($data['paymentMode']);
            $terms->cancellation_terms_mode = BookingTermsMode::from($data['cancellationMode']);

            if ($terms->payment_terms_mode === BookingTermsMode::Custom) {
                $terms->deposit_percent = (int) $data['depositPercent'];
                $terms->deposit_due_days_after_confirmation = (int) $data['depositDueDays'];
                $terms->balance_due_days_before_tour = (int) $data['balanceDueDays'];
            }
            $terms->save();

            if ($terms->cancellation_terms_mode === BookingTermsMode::Custom) {
                $this->saveTiers($guide, array_values((array) $data['tiers']), (int) $data['lastRetain']);
            }

            $this->savePaymentMethods($guide, $data);
        });

        $guide->unsetRelation('bookingTerms');
        $guide->unsetRelation('cancellationTiers');
    }

    /** One line, language-neutral: printed as-is in the guest booking confirmation mail. */
    public function bankDetailsText(string $holder, string $iban, ?string $bic): string
    {
        return collect([$holder, 'IBAN '.Iban::format($iban), $bic ? 'BIC '.$bic : null])
            ->filter()
            ->implode(' · ');
    }

    /** @param  list<array{days: mixed, retain: mixed}>  $steps  the "more than" steps, earliest first */
    private function saveTiers(User $guide, array $steps, int $lastRetain): void
    {
        $guide->cancellationTiers()->delete();

        $rows = array_map(fn (array $step) => [
            'more_than_days_before' => (int) $step['days'],
            'retain_percent' => (int) $step['retain'],
        ], $steps);
        $rows[] = ['more_than_days_before' => null, 'retain_percent' => $lastRetain];

        foreach ($rows as $i => $row) {
            $guide->cancellationTiers()->create($row + ['position' => $i + 1]);
        }
    }

    /**
     * Same columns the guide profile wrote before the move. An unchecked method keeps its stored
     * details (they are not sent to guests while it is off, spec 4.2).
     *
     * @param  array<string, mixed>  $data
     */
    private function savePaymentMethods(User $guide, array $data): void
    {
        $guide->bar_allowed = (bool) $data['barAllowed'];
        $guide->banktransfer_allowed = (bool) $data['bankAllowed'];
        $guide->paypal_allowed = (bool) $data['paypalAllowed'];
        if (filled($data['paypalDetails'] ?? null)) {
            $guide->paypaldetails = trim((string) $data['paypalDetails']);
        }

        if (filled($data['bankIban'] ?? null)) {
            $guide->banktransfer_holder = trim((string) $data['bankHolder']);
            $guide->banktransfer_iban = Iban::normalize($data['bankIban']);
            $guide->banktransfer_bic = filled($data['bankBic'] ?? null) ? strtoupper(preg_replace('/\s+/', '', (string) $data['bankBic'])) : null;
            $guide->banktransferdetails = $this->bankDetailsText($guide->banktransfer_holder, $guide->banktransfer_iban, $guide->banktransfer_bic);
        }

        $guide->save();
    }

    private function ibanFromText(?string $text): string
    {
        if (! $text || ! preg_match('/\b([A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){2,7}(?:\s?[A-Z0-9]{1,4})?)\b/i', $text, $m)) {
            return '';
        }

        return Iban::isValid($m[1]) ? Iban::format($m[1]) : '';
    }
}
