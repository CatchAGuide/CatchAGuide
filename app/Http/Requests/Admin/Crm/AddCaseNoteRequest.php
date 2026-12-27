<?php

namespace App\Http\Requests\Admin\Crm;

use App\Enums\Crm\ActivityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddCaseNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employees') !== null;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([ActivityType::Note->value, ActivityType::Call->value])],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return ['body' => __('crm.case.note_text')];
    }
}
