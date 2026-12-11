<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CashPaymentRequest extends FormRequest
{
    use NormalizesJsonIntegerFields;

    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['admin', 'accountant']) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $targetBefore = $this->input('student_fee_id');
        $this->normalizeJsonIntegerFields(['enrollment_id', 'student_fee_id', 'amount']);
        if ($targetBefore !== null && $this->input('student_fee_id') === null) {
            $this->merge(['student_fee_id' => 'invalid']);
        }
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'integer', 'min:1', 'max:9223372036854775807'],
            'amount' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'student_fee_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'note' => ['nullable', 'string', 'max:255', 'not_regex:/\x00/'],
        ];
    }
}
