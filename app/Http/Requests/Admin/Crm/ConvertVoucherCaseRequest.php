<?php

namespace App\Http\Requests\Admin\Crm;

use Illuminate\Validation\Rule;

/**
 * "Convert to order" in a voucher case: the tour, guests and price the customer chose.
 */
class ConvertVoucherCaseRequest extends CrmFormRequest
{
    public function rules(): array
    {
        return [
            'guiding_id' => ['required', 'integer', Rule::exists('guidings', 'id')],
            'guests' => ['required', 'integer', 'min:1', 'max:99'],
            'price' => ['required', 'numeric', 'min:1', 'max:100000'],
            'recipient_names' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'guiding_id' => __('crm.voucher.tour_id'),
            'guests' => __('crm.case.guests'),
            'price' => __('crm.voucher.price'),
            'recipient_names' => __('crm.voucher.recipient_names'),
        ];
    }
}
