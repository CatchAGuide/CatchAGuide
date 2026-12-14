<?php

namespace App\Http\Livewire\Guide;

use App\Enums\BookingTermsMode;
use App\Models\User;
use App\Rules\Iban;
use App\Services\Guide\Area\GuideOptimizationService;
use App\Services\Guide\BookingTerms\BookingTermsFormService;
use App\Services\Guide\BookingTerms\BookingTermsResolver;
use App\Support\GuideAreaNav;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Guide Area › Booking terms (/guide/booking-terms, Trello #1024): payment terms, payment methods
 * for guests and cancellation terms, one Save for the page. Thin: BookingTermsFormService loads,
 * validates and saves; BookingTermsResolver supplies the Catch A Guide standard shown read-only.
 */
#[Layout('layouts.guide-area')]
class BookingTerms extends Component
{
    // Payment terms
    public string $paymentMode = 'cag_standard';
    public string $depositPercent = '';
    public string $depositDueDays = '';
    public string $balanceDueDays = '';

    // Cancellation terms: the "More than X days" steps, then the last step's share kept.
    public string $cancellationMode = 'cag_standard';

    /** @var list<array{days: string, retain: string}> */
    public array $tiers = [];

    public string $lastRetain = '';

    // Payment methods for guests (moved from the guide profile)
    public bool $barAllowed = false;
    public bool $bankAllowed = false;
    public bool $paypalAllowed = false;
    public string $bankHolder = '';
    public string $bankIban = '';
    public string $bankBic = '';
    public string $paypalDetails = '';
    public string $legacyBankDetails = '';

    public function mount(BookingTermsFormService $form): void
    {
        $this->fill($form->state($this->guide()));
    }

    /** + Add step: half the day value of the step above (min 1), same share kept (spec 5.3). */
    public function addTier(): void
    {
        if (count($this->tiers) >= $this->maxSteps()) {
            return;
        }

        $above = end($this->tiers) ?: ['days' => '14', 'retain' => '0'];
        $this->tiers[] = [
            'days' => (string) max(1, intdiv((int) $above['days'], 2)),
            'retain' => (string) $above['retain'],
        ];
        $this->resetValidation('tiers*');
    }

    public function removeTier(int $index): void
    {
        if (count($this->tiers) <= 1 || ! array_key_exists($index, $this->tiers)) {
            return;
        }

        unset($this->tiers[$index]);
        $this->tiers = array_values($this->tiers);
        $this->resetValidation();
    }

    public function save(BookingTermsFormService $form, GuideOptimizationService $optimization): void
    {
        $this->tiers = array_values($this->tiers);
        $data = $this->validate($form->rules($this->all()), [], $this->attributeNames());

        $errors = $form->crossFieldErrors($data);
        if ($errors !== []) {
            foreach ($errors as $field => $message) {
                $this->addError($field, $message);
            }

            return;
        }

        $guide = $this->guide();
        $form->save($guide, $data);

        $this->legacyBankDetails = filled($data['bankIban'] ?? null) ? '' : $this->legacyBankDetails;
        if (filled($this->bankIban)) {
            $this->bankIban = Iban::format($this->bankIban);
        }

        $optimization->forget($guide);
        $this->dispatch('guide-area-toast', message: __('guide_area.booking_terms.saved'));
        $this->dispatch('guide-area-badges', badges: GuideAreaNav::badges($guide));
        $this->dispatch('booking-terms-saved');
    }

    public function render(BookingTermsResolver $resolver)
    {
        return view('livewire.guide.booking-terms', [
            'standard' => $resolver->standard(),
            'options' => (array) config('booking_terms.options', []),
            'customPayment' => $this->paymentMode === BookingTermsMode::Custom->value,
            'customCancellation' => $this->cancellationMode === BookingTermsMode::Custom->value,
            'maxSteps' => $this->maxSteps(),
        ])->title(__('guide_area.booking_terms.title'));
    }

    /** "More than" steps allowed: the configured maximum minus the fixed last step. */
    private function maxSteps(): int
    {
        return (int) config('booking_terms.tiers_max', 4) - 1;
    }

    /** @return array<string, string> */
    private function attributeNames(): array
    {
        $names = [
            'depositPercent' => __('guide_area.booking_terms.payment.deposit_amount'),
            'depositDueDays' => __('guide_area.booking_terms.payment.deposit_due'),
            'balanceDueDays' => __('guide_area.booking_terms.payment.balance_due'),
            'lastRetain' => __('guide_area.booking_terms.cancellation.keep'),
            'bankHolder' => __('guide_area.payments.account_holder'),
            'bankIban' => __('guide_area.payments.iban'),
            'bankBic' => __('guide_area.payments.bic'),
            'paypalDetails' => __('guide_area.payments.paypal_details'),
        ];
        foreach (array_keys($this->tiers) as $i) {
            $names["tiers.$i.days"] = __('guide_area.booking_terms.cancellation.days');
            $names["tiers.$i.retain"] = __('guide_area.booking_terms.cancellation.keep');
        }

        return $names;
    }

    private function guide(): User
    {
        /** @var User $user */
        $user = auth('web')->user();

        return $user;
    }
}
