<?php

namespace App\Services\Payments;

use DomainException;

final class PaymentAllocationException extends DomainException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
