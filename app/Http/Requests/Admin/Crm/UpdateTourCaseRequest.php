<?php

namespace App\Http\Requests\Admin\Crm;

/**
 * "Edit" in a tour case: guests, price and date of the booking.
 */
class UpdateTourCaseRequest extends CrmFormRequest
{
    public function rules(): array
    {
        return [
            'guests' => ['required', 'integer', 'min:1', 'max:99'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'date' => ['nullable', 'date', 'after_or_equal:today'],
            'send_emails' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'guests' => __('crm.case.guests'),
            'price' => __('crm.tour.price'),
            'date' => __('crm.tour.date'),
        ];
    }
}
