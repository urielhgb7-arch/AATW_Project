<?php

namespace App\Services\MobileMoney;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * @brief Adaptateur pour l'API Collections Sandbox de MTN MoMo (US-28).
 */
class MtnMomoSandboxGateway implements MobileMoneyGateway
{
    /**
     * @brief Envoie une demande `requesttopay` à l'API MTN MoMo Collections Sandbox.
     *
     * @param  string  $referenceId  UUID du paiement utilisé comme `X-Reference-Id`.
     * @param  int  $amount  Montant entier en FCFA.
     * @param  string  $payerPhone  Numéro MSISDN du payeur.
     * @param  string  $currency  Devise ISO (XOF).
     * @param  string  $payerMessage  Libellé affiché au payeur.
     * @return MomoRequestToPayResult Demande acceptée en attente de validation PIN.
     *
     * @throws MomoGatewayException Sur timeout (`isTransient = true`) ou rejet HTTP.
     */
    public function requestToPay(
        string $referenceId,
        int $amount,
        string $payerPhone,
        string $currency = 'XOF',
        string $payerMessage = 'Paiement frais de scolarité',
    ): MomoRequestToPayResult {
        $token = $this->getAccessToken();

        $headers = [
            'X-Reference-Id' => $referenceId,
            'X-Target-Environment' => (string) config('momo.environment', 'sandbox'),
            'Ocp-Apim-Subscription-Key' => $this->subscriptionKey(),
        ];

        $callbackUrl = config('momo.callback_url');
        if (is_string($callbackUrl) && $callbackUrl !== '') {
            $headers['X-Callback-Url'] = $callbackUrl;
        }

        try {
            $response = $this->httpClient()
                ->withToken($token)
                ->withHeaders($headers)
                ->post('/collection/v1_0/requesttopay', [
                    'amount' => (string) $amount,
                    'currency' => $currency,
                    'externalId' => $referenceId,
                    'payer' => [
                        'partyIdType' => 'MSISDN',
                        'partyId' => ltrim($payerPhone, '+'),
                    ],
                    'payerMessage' => $payerMessage,
                    'payeeNote' => 'Scolarité',
                ]);
        } catch (ConnectionException $exception) {
            throw new MomoGatewayException(
                'Délai dépassé lors de l’appel à la sandbox MoMo.',
                0,
                $exception,
                isTransient: true,
            );
        }

        if ($response->status() !== 202 && ! $response->successful()) {
            throw new MomoGatewayException(
                message: sprintf('Erreur MoMo Sandbox (%d) : %s', $response->status(), $response->body()),
                isTransient: $this->isUncertainStatus($response->status()),
            );
        }

        return new MomoRequestToPayResult(
            accepted: true,
            status: 'pending',
            providerRef: $referenceId,
        );
    }

    /**
     * @brief Interroge le statut d'une transaction auprès de l'API MTN MoMo.
     *
     * @param  string  $referenceId  UUID du paiement (`X-Reference-Id`).
     * @return MomoTransactionStatus Statut normalisé (`PENDING`, `SUCCESSFUL` ou `FAILED`).
     *
     * @throws MomoGatewayException Sur timeout ou erreur HTTP.
     */
    public function getTransactionStatus(string $referenceId): MomoTransactionStatus
    {
        $token = $this->getAccessToken();

        try {
            $response = $this->httpClient()
                ->withToken($token)
                ->withHeaders([
                    'X-Target-Environment' => (string) config('momo.environment', 'sandbox'),
                    'Ocp-Apim-Subscription-Key' => $this->subscriptionKey(),
                ])
                ->get("/collection/v1_0/requesttopay/{$referenceId}");
        } catch (ConnectionException $exception) {
            throw new MomoGatewayException(
                'Impossible de joindre la sandbox MoMo pour vérifier le statut.',
                0,
                $exception,
                isTransient: true,
            );
        }

        if ($response->failed()) {
            throw new MomoGatewayException(
                message: sprintf('Échec vérification statut MoMo (%d) : %s', $response->status(), $response->body()),
                isTransient: $this->isUncertainStatus($response->status()),
            );
        }

        $data = $response->json() ?? [];
        $rawStatus = strtoupper((string) ($data['status'] ?? MomoTransactionStatus::PENDING));
        $status = match ($rawStatus) {
            'SUCCESSFUL' => MomoTransactionStatus::SUCCESSFUL,
            'FAILED' => MomoTransactionStatus::FAILED,
            default => MomoTransactionStatus::PENDING,
        };

        return new MomoTransactionStatus(
            referenceId: filled($data['externalId'] ?? null) ? (string) $data['externalId'] : $referenceId,
            status: $status,
            providerRef: isset($data['financialTransactionId']) ? (string) $data['financialTransactionId'] : null,
            amount: isset($data['amount']) ? (int) $data['amount'] : null,
            currency: isset($data['currency']) ? (string) $data['currency'] : null,
            reason: isset($data['reason']) ? (string) $data['reason'] : null,
        );
    }

    /**
     * @brief Vérifie la signature HMAC SHA-256 en temps constant ; refuse si le secret est vide.
     *
     * @param  string  $rawPayload  Corps brut du webhook.
     * @param  string  $signature  Signature reçue.
     * @return bool `true` si la signature correspond au secret configuré.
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

    private function getAccessToken(): string
    {
        $apiUser = (string) config('momo.api_user', '');
        $apiKey = (string) config('momo.api_key', '');
        $keyFingerprint = substr(hash('sha256', $apiKey), 0, 12);
        $cacheKey = 'momo.sandbox.token.'.hash('sha256', $apiUser.'|'.$keyFingerprint.'|'.config('momo.environment'));

        // Le jeton OAuth MTN expire au bout de 3600 s : on le met en cache 50 min pour limiter les appels auth.
        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($apiUser, $apiKey): string {
            try {
                $response = $this->httpClient()
                    ->withBasicAuth($apiUser, $apiKey)
                    ->withHeaders([
                        'Ocp-Apim-Subscription-Key' => $this->subscriptionKey(),
                    ])
                    ->post('/collection/token/');
            } catch (ConnectionException $exception) {
                throw new MomoGatewayException(
                    'Impossible d’obtenir un jeton d’accès MoMo Sandbox.',
                    0,
                    $exception,
                    isTransient: true,
                );
            }

            if ($response->failed()) {
                throw new MomoGatewayException(
                    message: sprintf('Authentification MoMo Sandbox refusée (%d).', $response->status()),
                    isTransient: $this->isUncertainStatus($response->status()),
                );
            }

            $token = (string) $response->json('access_token', '');
            if ($token === '') {
                throw new MomoGatewayException(
                    message: 'Réponse MoMo Sandbox sans access_token.',
                    isTransient: true,
                );
            }

            return $token;
        });
    }

    private function isUncertainStatus(int $status): bool
    {
        return $status === 408 || $status === 429 || $status >= 500;
    }

    private function httpClient(): PendingRequest
    {
        $baseUrl = rtrim((string) config('momo.base_url', ''), '/');
        if ($baseUrl === '') {
            throw new MomoGatewayException('MOMO_BASE_URL est manquant pour la passerelle sandbox.');
        }

        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('momo.timeout', 15));
    }

    private function subscriptionKey(): string
    {
        return (string) config('momo.subscription_key', '');
    }
}
