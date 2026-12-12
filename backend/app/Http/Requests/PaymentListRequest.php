<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PaymentListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['admin', 'accountant', 'secretary', 'guardian']) ?? false;
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'status' => ['sometimes', Rule::in(['initiated', 'pending', 'succeeded', 'failed', 'cancelled', 'refunded'])],
            'method' => ['sometimes', Rule::in(['cash', 'momo', 'bank'])],
            'class_id' => ['sometimes', 'integer', 'min:1', 'max:9223372036854775807'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'between:1,2147483647'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
