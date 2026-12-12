<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RefundStoreRequest extends FormRequest
{
    use NormalizesJsonIntegerFields;

    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['admin', 'accountant']) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeJsonIntegerFields(['amount']);
    }

    public function rules(): array
    {
        return [
            'payment_uuid' => ['required', 'uuid'],
            'amount' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'reason' => ['required', 'string', 'max:500', 'not_regex:/\x00/'],
        ];
    }
}
