<?php

namespace App\Services\MobileMoney;

use RuntimeException;
use Throwable;

/**
 * @brief Exception levée par les adaptateurs Mobile Money.
 *
 * `$isTransient` distingue un timeout réseau (le paiement reste `pending` pour
 * réconciliation) d'un refus explicite de l'opérateur (le paiement passe `failed`).
 */
class MomoGatewayException extends RuntimeException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        public readonly bool $isTransient = false,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
