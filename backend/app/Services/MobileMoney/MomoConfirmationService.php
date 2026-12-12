<?php

namespace App\Services\MobileMoney;

use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Events\PaymentSucceeded;
use App\Models\Payment;
use App\Services\Payments\VerifiedMomoPayment;
use App\Services\Payments\VerifiedPaymentEvidence;
use App\Services\Payments\VerifiedPaymentResult;
use Illuminate\Support\Facades\DB;

/**
 * @brief Confirmation d'un paiement Mobile Money (US-18).
 *
 * Point unique de passage entre le webhook et le polling : le statut est
 * toujours revérifié auprès de la passerelle, puis appliqué sous verrou.
 *
 * Un succès n'est jamais écrit à la main : il passe par `VerifiedMomoPayment`
 * (US-23), qui répartit le montant sur les frais de l'inscription et ouvre un
 * rapprochement si la preuve opérateur ne concorde pas. La preuve est
 * construite à partir de la réponse serveur de la passerelle, jamais du corps
 * du webhook.
 *
 * Idempotence : un paiement déjà tranché est ignoré. Un double webhook ne
 * produit donc ni second crédit ni seconde notification.
 */
class MomoConfirmationService
{
    public function __construct(
        private readonly MobileMoneyGateway $gateway,
        private readonly VerifiedMomoPayment $verified,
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
        if ($status->isSuccessful()) {
            return $this->confirmSuccess($payment, $status);
        }

        if ($status->isFailed()) {
            return $this->confirmFailure($payment, $status);
        }

        // Encore `pending` : rien à faire, le job de polling reprendra.
        return $payment;
    }

    /**
     * Indique si le paiement attend une revue manuelle (rapprochement ouvert).
     */
    public function requiresReconciliation(Payment $payment): bool
    {
        return DB::table('payment_reconciliation_cases')
            ->where('payment_id', $payment->getKey())
            ->whereNull('resolved_at')
            ->exists();
    }

    /**
     * Succès vérifié auprès de l'opérateur : statut et répartition sont
     * appliqués par `VerifiedMomoPayment`, puis l'événement part une fois la
     * transaction terminée (un rollback ne notifie personne).
     */
    private function confirmSuccess(Payment $payment, MomoTransactionStatus $status): Payment
    {
        $result = $this->verified->confirm($payment, new VerifiedPaymentEvidence(
            referenceId: $status->referenceId,
            providerRef: $status->providerRef,
            amount: $status->amount,
            currency: $status->currency,
        ));

        // Un paiement déjà réparti (double webhook) ne renotifie personne.
        if ($result->outcome === VerifiedPaymentResult::ALLOCATED) {
            $confirmed = $result->payment;
            event(new PaymentSucceeded($confirmed));
        }

        return $result->payment;
    }

    /**
     * Refus explicite de l'opérateur : seul ce cas donne `failed`. Un
     * rapprochement déjà ouvert garde la main sur le paiement.
     */
    private function confirmFailure(Payment $payment, MomoTransactionStatus $status): Payment
    {
        $failed = DB::transaction(function () use ($payment, $status): ?Payment {
            /** @var Payment $locked */
            $locked = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (DB::table('payment_reconciliation_cases')->where('payment_id', $locked->id)->exists()) {
                return null;
            }

            if (! in_array($locked->status, [PaymentStatus::Initiated, PaymentStatus::Pending], true)) {
                return null;
            }

            $locked->forceFill([
                'status' => PaymentStatus::Failed,
                'provider_ref' => filled($status->providerRef) ? $status->providerRef : $locked->provider_ref,
            ])->save();

            return $locked;
        });

        if ($failed !== null) {
            event(new PaymentFailed($failed, $status->reason));

            return $failed;
        }

        return $payment->refresh();
    }
}
