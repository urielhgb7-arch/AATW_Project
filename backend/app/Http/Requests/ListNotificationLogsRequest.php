<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres de l'historique des notifications (story US-39).
 */
class ListNotificationLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // L'accès est contrôlé par la route (auth:sanctum) et le contrôleur.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'guardian_id' => ['nullable', 'integer', 'exists:guardians,id'],
            'channel' => ['nullable', Rule::in(['email', 'in_app', 'sms'])],
            'status' => ['nullable', Rule::in(['sent', 'failed', 'queued'])],
            'template_key' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'guardian_id.exists' => 'Ce parent n’existe pas.',
            'channel.in' => 'Canal invalide : utilisez email, in_app ou sms.',
            'status.in' => 'Statut invalide : utilisez sent, failed ou queued.',
            'to.after_or_equal' => 'La date de fin doit être postérieure à la date de début.',
        ];
    }
}
