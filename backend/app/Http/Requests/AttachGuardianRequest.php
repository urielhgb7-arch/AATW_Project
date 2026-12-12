<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AttachGuardianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('student')) ?? false;
    }

    public function rules(): array
    {
        return [
            'guardian_id' => ['required', 'integer', 'min:1', 'max:9223372036854775807', Rule::exists('guardians', 'id')],
            'relationship' => ['required', Rule::in(['father', 'mother', 'tutor', 'other'])],
            'is_payer' => ['sometimes', 'boolean'],
        ];
    }
}
