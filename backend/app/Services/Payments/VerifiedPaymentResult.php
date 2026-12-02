<?php

namespace App\Services\Payments;

use App\Models\Payment;

final readonly class VerifiedPaymentResult
{
    public const ALLOCATED = 'allocated';

    public const REPLAY = 'already_allocated';

    public const RECONCILIATION = 'reconciliation_required';

    public function __construct(
        public Payment $payment,
        public string $outcome,
        public ?int $reconciliationCaseId = null,
    ) {}
}
