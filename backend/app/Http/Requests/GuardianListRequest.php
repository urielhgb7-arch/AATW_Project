<?php

namespace App\Http\Requests;

use App\Models\Guardian;
use Illuminate\Foundation\Http\FormRequest;

final class GuardianListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Guardian::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'page' => ['sometimes', 'required', 'integer', 'between:1,2147483647'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ];
    }
}
