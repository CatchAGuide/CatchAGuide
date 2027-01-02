<?php

namespace App\Http\Requests\Admin\Crm;

use App\Enums\Crm\CaseStatus;
use App\Models\Crm\CrmCase;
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
            'status' => ['required', Rule::in($this->allowedSteps())],
            'lost_reason' => ['nullable', 'string', 'max:2000', Rule::requiredIf($this->input('status') === CaseStatus::Lost->value)],
        ];
    }

    /**
     * The steps of the case's product (contact cases have no Offer sent, Booked or Completed).
     *
     * @return list<string>
     */
    private function allowedSteps(): array
    {
        $case = $this->route('crmCase');
        $steps = $case instanceof CrmCase ? $case->product_type->steps() : CaseStatus::cases();

        return array_map(fn (CaseStatus $step) => $step->value, $steps);
    }

    public function attributes(): array
    {
        return ['lost_reason' => __('crm.case.lost_reason')];
    }
}
