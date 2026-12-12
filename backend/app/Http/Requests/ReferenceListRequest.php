<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReferenceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization is performed by the route policy middleware.
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'between:1,2147483647'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'academic_year_id' => ['sometimes', 'integer', 'min:1'],
            'level' => ['sometimes', 'string', 'max:255'],
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 20);
    }
}
