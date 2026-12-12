<?php

namespace App\Services\Payments;

use App\Models\Payment;

/**
 * Data returned by a server-to-server operator status lookup, not by the client
 * or the webhook payload. Construct this only after an operator SUCCESSFUL.
 */
final readonly class VerifiedPaymentEvidence
{
    public function __construct(
        public string $referenceId,
        public ?string $providerRef,
        public ?int $amount,
        public ?string $currency,
    ) {}

    /** Check against the locked payment; provenance still requires a server-side gateway lookup. */
    public function issueFor(Payment $payment): ?string
    {
        if ($payment->method !== 'momo') {
            return 'unexpected_payment_method';
        }
        if (! self::isStorableText($this->referenceId)
            || ! self::isStorableText($this->providerRef)
            || ! self::isStorableText($this->currency)) {
            return 'operator_evidence_invalid_text';
        }
        if ($this->referenceId === '' || ! hash_equals((string) $payment->uuid, $this->referenceId)) {
            return 'operator_reference_mismatch';
        }
        if ($this->providerRef !== null && mb_strlen($this->providerRef) > 255) {
            return 'provider_reference_too_long';
        }
        if ($this->amount === null || $this->currency === null || trim($this->currency) === '') {
            return 'operator_evidence_incomplete';
        }
        if ($this->amount !== (int) $payment->amount) {
            return 'operator_amount_mismatch';
        }
        if (strtoupper(trim($this->currency)) !== 'XOF') {
            return 'operator_currency_mismatch';
        }

        return null;
    }

    public static function isStorableText(?string $value): bool
    {
        return $value === null || (! str_contains($value, "\0") && mb_check_encoding($value, 'UTF-8'));
    }

    /** @return array{reference: string, provider_ref: ?string, currency: ?string} */
    public function rawTextBase64(): array
    {
        return [
            'reference' => base64_encode($this->referenceId),
            'provider_ref' => $this->providerRef === null ? null : base64_encode($this->providerRef),
            'currency' => $this->currency === null ? null : base64_encode($this->currency),
        ];
    }
}
