<?php

namespace App\Events;

use App\Models\Payment;

/**
 * @brief Paiement confirmé par l'opérateur Mobile Money (US-18).
 *
 * Émis une seule fois par paiement, après vérification du statut auprès de la
 * passerelle. Les notifications parent (US-29) et la répartition (US-23)
 * s'abonnent à cet événement.
 */
final class PaymentSucceeded
{
    public function __construct(
        public readonly Payment $payment,
    ) {}
}
