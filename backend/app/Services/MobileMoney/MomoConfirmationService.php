<?php

namespace App\Services\MobileMoney;

use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Events\PaymentSucceeded;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * @brief Confirmation d'un paiement Mobile Money (US-18).
 *
 * Point unique de passage entre le webhook et le polling : le statut est
 * toujours revérifié auprès de la passerelle, puis appliqué sous verrou.
 *
 * Idempotence : un paiement déjà `succeeded` ou `failed` est ignoré. Un double
 * webhook ne produit donc ni second crédit ni seconde notification.
 */
class MomoConfirmationService
{
    public function __construct(
        private readonly MobileMoneyGateway $gateway,
    ) {}

    /**
     * Vérifie la signature HMAC du webhook (délégué à la passerelle active).
     */
    public function verifySignature(string $rawPayload, string $signature): bool
    {
        return $this->gateway->verifyWebhookSignature($rawPayload, $signature);
    }

    /**
     * Interroge la passerelle puis applique le statut obtenu.
     */
    public function confirmFromGateway(Payment $payment): Payment
    {
        return $this->apply($payment, $this->gateway->getTransactionStatus($payment->uuid));
    }

    /**
     * Applique un statut normalisé à un paiement, une seule fois.
     */
    public function apply(Payment $payment, MomoTransactionStatus $status): Payment
    {
        [$locked, $outcome] = DB::transaction(function () use ($payment, $status): array {
            /** @var Payment $locked */
            $locked = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Paiement déjà tranché : on ne rejoue rien (double webhook, retry).
            if (in_array($locked->status, [PaymentStatus::Succeeded, PaymentStatus::Failed], true)) {
                return [$locked, null];
            }

            if ($status->isSuccessful()) {
                $locked->forceFill([
                    'status' => PaymentStatus::Succeeded,
                    'provider_ref' => filled($status->providerRef) ? $status->providerRef : $locked->provider_ref,
                    'paid_at' => $locked->paid_at ?? now(),
                ])->save();

                return [$locked, 'succeeded'];
            }

            if ($status->isFailed()) {
                $locked->forceFill([
                    'status' => PaymentStatus::Failed,
                    'provider_ref' => filled($status->providerRef) ? $status->providerRef : $locked->provider_ref,
                ])->save();

                return [$locked, 'failed'];
            }

            // Encore `pending` : rien à faire, le job de polling reprendra.
            return [$locked, null];
        });

        // Événements émis hors transaction : un rollback ne notifie personne.
        match ($outcome) {
            'succeeded' => event(new PaymentSucceeded($locked)),
            'failed' => event(new PaymentFailed($locked, $status->reason)),
            default => null,
        };

        return $locked;
    }
}
