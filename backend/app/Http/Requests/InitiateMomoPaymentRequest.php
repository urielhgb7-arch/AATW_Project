<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * @brief Valide l'initiation d'un paiement Mobile Money (montant entier FCFA, téléphone, inscription).
 */
class InitiateMomoPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasAnyRole(['guardian', 'secretary']);
    }

    public function rules(): array
    {
        return [
            'enrollment_id' => ['required', 'integer', 'exists:enrollments,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'payer_phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/'],
            'student_fee_id' => ['nullable', 'integer', 'exists:student_fees,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.integer' => 'Le montant doit être un entier en FCFA sans décimales.',
            'amount.min' => 'Le montant doit être supérieur à zéro.',
            'payer_phone.regex' => 'Le numéro Mobile Money doit contenir entre 8 et 15 chiffres.',
        ];
    }
}
