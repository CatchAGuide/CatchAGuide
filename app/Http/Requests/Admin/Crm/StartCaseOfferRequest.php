<?php

namespace App\Http\Requests\Admin\Crm;

/**
 * "Create offer" in a camp or trip case; a hand-made case without a listing picks one here.
 */
class StartCaseOfferRequest extends CrmFormRequest
{
    public function rules(): array
    {
        return ['listing_id' => ['nullable', 'integer', 'min:1']];
    }
}
