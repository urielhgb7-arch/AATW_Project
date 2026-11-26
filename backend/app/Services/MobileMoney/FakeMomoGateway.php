<?php

namespace App\Services\MobileMoney;

use Illuminate\Support\Facades\Cache;

/**
 * @brief Simulateur Mobile Money réservé aux environnements `local` et `testing` (US-05 / US-18).
 *
 * Règle déterministe selon le numéro payeur :
 * - finissant par `99` : échec (`FAILED`)
 * - finissant par `00` : reste en attente (`PENDING`)
 * - autre numéro : succès (`SUCCESSFUL`)
 */
class FakeMomoGateway implements MobileMoneyGateway
{
    /**
     * @brief Enregistre le numéro en cache pour simuler un statut déterministe lors du polling.
     *
     * @param  string  $referenceId  UUID du paiement.
     * @param  int  $amount  Montant entier en FCFA.
     * @param  string  $payerPhone  Numéro simulant l'issue (`*99`, `*00`, autre).
     * @param  string  $currency  Devise (XOF par défaut).
     * @param  string  $payerMessage  Libellé de l'opération.
     * @return MomoRequestToPayResult Demande acceptée en statut `pending`.
     */
    public function requestToPay(
        string $referenceId,
        int $amount,
        string $payerPhone,
        string $currency = 'XOF',
        string $payerMessage = 'Paiement frais de scolarité',
    ): MomoRequestToPayResult {
        Cache::put($this->cacheKey($referenceId), [
            'phone' => $payerPhone,
            'amount' => $amount,
            'currency' => $currency,
        ], now()->addHour());

        return new MomoRequestToPayResult(
            accepted: true,
            status: 'pending',
            providerRef: 'FAKE-'.$referenceId,
        );
    }

    /**
     * @brief Retourne le statut simulé à partir du numéro mémorisé (ou de la référence directe).
     *
     * @param  string  $referenceId  UUID du paiement ou référence de test.
     * @return MomoTransactionStatus Statut calculé (`FAILED`, `PENDING` ou `SUCCESSFUL`).
     */
    public function getTransactionStatus(string $referenceId): MomoTransactionStatus
    {
        $cached = Cache::get($this->cacheKey($referenceId));
        $subject = is_array($cached) && isset($cached['phone'])
            ? (string) $cached['phone']
            : $referenceId;

        $status = $this->resolveStatusForSubject($subject);

        return new MomoTransactionStatus(
            referenceId: $referenceId,
            status: $status,
            providerRef: 'FAKE-FIN-'.$referenceId,
            amount: is_array($cached) && isset($cached['amount']) ? (int) $cached['amount'] : null,
            currency: is_array($cached) && isset($cached['currency']) ? (string) $cached['currency'] : null,
            reason: $status === MomoTransactionStatus::FAILED ? 'SIMULATED_FAILURE' : null,
        );
    }

    /**
     * @brief Vérifie la signature HMAC SHA-256 en temps constant ; refuse si le secret est vide.
     *
     * @param  string  $rawPayload  Corps brut du webhook.
     * @param  string  $signature  Signature hexadécimale reçue.
     * @return bool `true` si la signature est valide, `false` sinon.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool
    {
        $secret = (string) config('momo.webhook_secret', '');
        if ($secret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);

        return hash_equals($expected, $signature);
    }

    private function resolveStatusForSubject(string $subject): string
    {
        $trimmed = trim($subject);

        if (str_ends_with($trimmed, '99')) {
            return MomoTransactionStatus::FAILED;
        }

        if (str_ends_with($trimmed, '00')) {
            return MomoTransactionStatus::PENDING;
        }

        return MomoTransactionStatus::SUCCESSFUL;
    }

    private function cacheKey(string $referenceId): string
    {
        return 'momo.fake.'.$referenceId;
    }
}
