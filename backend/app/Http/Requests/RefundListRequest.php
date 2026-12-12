<?php

namespace App\Http\Requests;

use App\Enums\RefundStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RefundListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(RefundStatus::class)],
            'page' => ['sometimes', 'integer', 'between:1,2147483647'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
