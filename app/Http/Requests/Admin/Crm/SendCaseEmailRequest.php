<?php

namespace App\Http\Requests\Admin\Crm;

/**
 * "Write email" in a case (D19, D38).
 */
class SendCaseEmailRequest extends CrmFormRequest
{
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'suggestions' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['subject' => __('crm.mail.subject'), 'body' => __('crm.mail.body')];
    }
}
