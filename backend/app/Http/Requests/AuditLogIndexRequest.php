<?php

namespace App\Http\Requests;

use App\Support\AuditSubjects;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditLogIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le rôle est vérifié par le middleware `role:admin` de la route.
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject' => ['sometimes', 'string', Rule::in(array_keys(AuditSubjects::MAP))],
            'subject_id' => ['required_with:subject', 'integer', 'min:1'],
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'action' => ['sometimes', 'string', Rule::in(['created', 'updated', 'deleted'])],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
