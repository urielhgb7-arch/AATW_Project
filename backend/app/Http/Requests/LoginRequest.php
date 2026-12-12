<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * US-03 : corps de POST /auth/login (schéma du contrat OpenAPI).
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route publique : l'utilisateur n'a pas encore de jeton.
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Messages en français : le projet n'a pas de dossier lang/fr, sans cela
     * le frontend recevrait des clés brutes du type « validation.required ».
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => "L'adresse e-mail est obligatoire.",
            'email.email' => "L'adresse e-mail n'est pas valide.",
            'email.max' => "L'adresse e-mail est trop longue.",
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.string' => 'Le mot de passe est invalide.',
        ];
    }
}
