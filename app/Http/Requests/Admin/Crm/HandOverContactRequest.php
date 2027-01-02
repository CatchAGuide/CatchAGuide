<?php

namespace App\Http\Requests\Admin\Crm;

use App\Enums\Crm\ProductType;
use Illuminate\Validation\Rule;

/**
 * Hand-over of a contact case to a product case (Phase 7).
 */
class HandOverContactRequest extends CrmFormRequest
{
    public function rules(): array
    {
        return [
            'product' => ['required', Rule::in([ProductType::Tour->value, ProductType::Camp->value, ProductType::Trip->value, ProductType::Voucher->value])],
            'listing_id' => ['nullable', 'integer', 'min:1'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:99'],
            'travel_from' => ['nullable', 'date'],
            'travel_to' => ['nullable', 'date', 'after_or_equal:travel_from'],
        ];
    }

    public function attributes(): array
    {
        return [
            'product' => __('crm.handover.product'),
            'listing_id' => __('crm.handover.listing_id'),
            'guests' => __('crm.case.guests'),
            'travel_from' => __('crm.add.travel_from'),
            'travel_to' => __('crm.add.travel_to'),
        ];
    }
}
