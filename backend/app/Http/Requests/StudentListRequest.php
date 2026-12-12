<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;

final class StudentListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Student::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'class_id' => ['sometimes', 'required', 'integer', 'min:1', 'max:9223372036854775807'],
            'page' => ['sometimes', 'required', 'integer', 'between:1,2147483647'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ];
    }
}
