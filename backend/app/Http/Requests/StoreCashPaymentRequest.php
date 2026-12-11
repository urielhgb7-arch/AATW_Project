<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCashPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'enrollment_id' => ['required', 'integer', 'exists:enrollments,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'student_fee_id' => ['nullable', 'integer', 'exists:student_fees,id'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.integer' => 'Le montant doit être un entier en FCFA sans décimales.',
            'amount.min' => 'Le montant doit être supérieur à zéro.',
        ];
    }
}
