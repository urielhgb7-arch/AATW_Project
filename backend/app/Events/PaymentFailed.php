<?php

namespace App\Events;

use App\Models\Payment;

/**
 * @brief Paiement refusé ou échoué chez l'opérateur Mobile Money (US-18).
 *
 * Émis une seule fois par paiement, après vérification du statut auprès de la
 * passerelle. US-29 l'utilise pour prévenir le parent.
 */
final class PaymentFailed
{
    public function __construct(
        public readonly Payment $payment,
        public readonly ?string $reason = null,
    ) {}
}
