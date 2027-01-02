<?php

namespace App\Http\Requests\Admin\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Follow-up quick picks (tomorrow, in 3 days, next week) or a chosen date; "none" clears it.
 */
class SetFollowUpRequest extends FormRequest
{
    public const PICKS = ['tomorrow' => 1, 'three_days' => 3, 'next_week' => 7];

    public function authorize(): bool
    {
        return $this->user('employees') !== null;
    }

    public function rules(): array
    {
        return [
            'pick' => ['required', Rule::in([...array_keys(self::PICKS), 'date', 'none'])],
            'date' => ['nullable', 'required_if:pick,date', 'date', 'after_or_equal:today'],
        ];
    }

    public function followUpDate(): ?Carbon
    {
        $pick = $this->validated('pick');

        return match (true) {
            $pick === 'none' => null,
            $pick === 'date' => Carbon::parse($this->validated('date'))->startOfDay(),
            default => Carbon::today()->addDays(self::PICKS[$pick]),
        };
    }

    public function attributes(): array
    {
        return ['date' => __('crm.case.follow_up')];
    }
}
