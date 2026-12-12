<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SchoolClassRequest extends FormRequest
{
    use NormalizesJsonIntegerFields;

    protected function prepareForValidation(): void
    {
        $this->normalizeJsonIntegerFields(['academic_year_id', 'capacity']);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['bail', 'required', 'integer:strict', 'min:1', 'exists:academic_years,id'],
            'name' => ['required', 'string', 'max:255'],
            'level' => ['required', 'string', 'max:255'],
            'capacity' => ['sometimes', 'integer:strict', 'between:1,2147483647'],
        ];
    }
}
