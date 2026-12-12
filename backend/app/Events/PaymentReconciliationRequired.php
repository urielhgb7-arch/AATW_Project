<?php

namespace App\Events;

/** A durable case exists; consumers may send an administrative alert. */
final readonly class PaymentReconciliationRequired
{
    public function __construct(
        public int $caseId,
        public string $paymentUuid,
        public string $reason,
    ) {}
}
