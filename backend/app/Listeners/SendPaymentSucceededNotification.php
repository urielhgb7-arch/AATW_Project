<?php

namespace App\Listeners;

use App\Events\PaymentSucceeded;
use App\Services\Notifications\PaymentNotifier;

/**
 * @brief Prévenir le parent après un paiement confirmé (US-29).
 *
 * L'événement est émis par US-18 une fois la transaction terminée : ce
 * listener ne modifie aucun statut et ne répartit rien, il délègue seulement
 * l'envoi au `PaymentNotifier`.
 */
class SendPaymentSucceededNotification
{
    public function __construct(
        private readonly PaymentNotifier $notifier,
    ) {}

    public function handle(PaymentSucceeded $event): void
    {
        $this->notifier->paymentSucceeded($event->payment);
    }
}
