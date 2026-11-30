<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AcademicYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'label' => ['bail', 'required', 'string', 'max:255', Rule::unique('academic_years', 'label')->ignore($this->route('academicYear')?->id)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'is_current' => ['sometimes', 'boolean:strict'],
        ];
    }
}
