<?php

namespace App\Http\Requests\Admin\Crm;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of the case page forms: employees only.
 */
abstract class CrmFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employees') !== null;
    }
}
