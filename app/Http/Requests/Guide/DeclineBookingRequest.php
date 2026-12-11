<?php

namespace App\Http\Requests\Guide;

use App\Http\Requests\RejectionRequest;
use App\Services\Guide\Area\GuideBookingService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/guide/bookings/{id}/decline: the decline rules (message length
 * as the emailed decline form, 1–3 future alternative dates). Whether the dates are still
 * bookable is checked by the controller once the booking is known.
 */
class DeclineBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:'.RejectionRequest::MIN_MESSAGE, 'max:'.RejectionRequest::MAX_MESSAGE],
            'alternative_dates' => ['required', 'array', 'min:1', 'max:'.GuideBookingService::DECLINE_DATES],
            'alternative_dates.*' => ['required', 'date_format:Y-m-d', 'after:today', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'message.required' => __('checkout.reject.errors.message_min', ['min' => RejectionRequest::MIN_MESSAGE]),
            'message.min' => __('checkout.reject.errors.message_min', ['min' => RejectionRequest::MIN_MESSAGE]),
            'alternative_dates.required' => __('checkout.reject.errors.dates_required'),
            'alternative_dates.min' => __('checkout.reject.errors.dates_required'),
            'alternative_dates.*.after' => __('checkout.reject.errors.date_unavailable'),
            'alternative_dates.*.date_format' => __('checkout.reject.errors.date_unavailable'),
        ];
    }

    /** @return list<string> */
    public function dates(): array
    {
        $dates = array_values(array_unique(array_map('strval', (array) $this->validated('alternative_dates'))));
        sort($dates);

        return $dates;
    }
}
