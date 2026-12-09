<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EnrollmentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['bail', 'required', 'integer', 'min:1', 'exists:students,id'],
            'academic_year_id' => ['bail', 'required', 'integer', 'min:1', 'exists:academic_years,id'],
            'class_id' => ['bail', 'required', 'integer', 'min:1', 'exists:classes,id'],
            'discount_amount' => ['sometimes', 'integer', 'min:0'],
            'optional_fee_type_ids' => ['sometimes', 'array'],
            'optional_fee_type_ids.*' => ['integer', 'min:1'],
        ];
    }
}
