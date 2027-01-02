<?php

namespace App\Http\Requests\Admin\Crm;

use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\ProductType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Add case": a request taken by phone, WhatsApp or email.
 */
class StoreCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employees') !== null;
    }

    public function rules(): array
    {
        return [
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['string', Rule::in(array_map(fn (ProductType $p) => $p->value, ProductType::manual()))],
            'channel' => ['required', Rule::in(array_map(fn (CaseChannel $c) => $c->value, CaseChannel::manual()))],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255', 'required_without:customer_phone'],
            'customer_phone' => ['nullable', 'string', 'max:255', 'required_without:customer_email'],
            'language' => ['nullable', Rule::in(['de', 'en'])],
            'guests' => ['nullable', 'integer', 'min:1', 'max:500'],
            'travel_from' => ['nullable', 'date'],
            'travel_to' => ['nullable', 'date', 'after_or_equal:travel_from'],
            'date_flexible' => ['nullable', 'boolean'],
            'country' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'accommodations' => ['nullable', 'integer', 'min:0', 'max:50'],
            'boats' => ['nullable', 'integer', 'min:0', 'max:50'],
            'request' => ['nullable', 'string', 'max:5000'],
            'call_note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return __('crm.add.attributes');
    }
}
