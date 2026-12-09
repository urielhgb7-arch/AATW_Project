<?php

namespace App\Listeners;

use App\Events\PaymentFailed;
use App\Services\Notifications\PaymentNotifier;

/**
 * @brief Prévenir le parent après un refus explicite de l'opérateur (US-29).
 *
 * Comme pour le succès, aucune écriture métier n'est faite ici : US-18 a déjà
 * tranché le paiement, le listener se contente d'informer le parent.
 */
class SendPaymentFailedNotification
{
    public function __construct(
        private readonly PaymentNotifier $notifier,
    ) {}

    public function handle(PaymentFailed $event): void
    {
        $this->notifier->paymentFailed($event->payment);
    }
}
