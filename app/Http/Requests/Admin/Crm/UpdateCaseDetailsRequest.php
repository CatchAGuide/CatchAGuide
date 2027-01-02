<?php

namespace App\Http\Requests\Admin\Crm;

use Illuminate\Validation\Rule;

/**
 * Customer and request data of a case entered by hand, before it has its legacy record.
 */
class UpdateCaseDetailsRequest extends CrmFormRequest
{
    public function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'language' => ['nullable', Rule::in(['de', 'en'])],
            'listing_id' => ['nullable', 'integer', 'min:1'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:99'],
            'travel_from' => ['nullable', 'date'],
            'travel_to' => ['nullable', 'date', 'after_or_equal:travel_from'],
        ];
    }

    public function attributes(): array
    {
        return array_combine(
            array_keys($this->rules()),
            array_map(fn (string $field) => __('crm.details.fields.'.$field), array_keys($this->rules())),
        );
    }
}
