<?php

namespace App\Http\Requests\Admin\Crm;

use App\Enums\Crm\CaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Edit" status in the case: any step by hand, Closed included; Lost needs a reason (D14).
 */
class ChangeCaseStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employees') !== null;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(CaseStatus::class)],
            'lost_reason' => ['nullable', 'string', 'max:2000', Rule::requiredIf($this->input('status') === CaseStatus::Lost->value)],
        ];
    }

    public function attributes(): array
    {
        return ['lost_reason' => __('crm.case.lost_reason')];
    }
}
