<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:255', Rule::unique('fee_types', 'code')->ignore($this->route('feeType')?->id)],
            'label' => ['required', 'string', 'max:255'],
            'kind' => ['bail', 'required', 'string', Rule::in(['registration', 'tuition', 'general'])],
            'is_mandatory' => ['required', 'boolean:strict'],
        ];
    }
}
