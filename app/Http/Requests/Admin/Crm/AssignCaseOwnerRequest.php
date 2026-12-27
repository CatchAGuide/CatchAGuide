<?php

namespace App\Http\Requests\Admin\Crm;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignCaseOwnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employees') !== null;
    }

    public function rules(): array
    {
        return [
            'owner_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
        ];
    }

    public function owner(): ?Employee
    {
        $id = $this->validated('owner_id');

        return $id ? Employee::query()->find($id) : null;
    }
}
