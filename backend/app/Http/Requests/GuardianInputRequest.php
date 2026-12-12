<?php

namespace App\Http\Requests;

use App\Models\Guardian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuardianInputRequest extends FormRequest
{
    public function authorize(): bool
    {
        $guardian = $this->route('guardian');

        return $this->user()?->can($guardian ? 'update' : 'create', $guardian ?: Guardian::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'phone_momo' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/D', Rule::unique('guardians', 'phone_momo')->ignore($this->route('guardian')?->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'email_notifications' => ['sometimes', 'boolean'],
        ];
    }
}
