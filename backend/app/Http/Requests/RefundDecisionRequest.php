<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Corps de `approve` (vide), `reject` (motif) et `process` (référence du transfert). */
final class RefundDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return match (true) {
            $this->routeIs('api.refunds.process') => ['provider_ref' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/']],
            $this->routeIs('api.refunds.reject') => ['reason' => ['required', 'string', 'max:500', 'not_regex:/\x00/']],
            default => [],
        };
    }
}
