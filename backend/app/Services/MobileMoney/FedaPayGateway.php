<?php

namespace App\Services\MobileMoney;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * @brief Adaptateur pour l'agrégateur FedaPay (Sandbox) (US-28).
 *
 * Permet d'encaisser MTN MoMo, Moov Money, etc. via une seule API REST
 * tout en respectant le contrat `MobileMoneyGateway`.
 */
class FedaPayGateway implements MobileMoneyGateway
{
    private const DEFAULT_SANDBOX_URL = 'https://sandbox-api.fedapay.com/v1';

    private const SIGNATURE_TOLERANCE_SECONDS = 300;

    /**
     * @brief Crée la transaction FedaPay, génère son jeton et déclenche le push USSD Mobile Money.
     *
     * @param  string  $referenceId  UUID unique du paiement stocké en métadonnées FedaPay.
     * @param  int  $amount  Montant entier en FCFA.
     * @param  string  $payerPhone  Numéro du payeur.
     * @param  string  $currency  Devise ISO (XOF).
     * @param  string  $payerMessage  Description de la transaction.
     * @return MomoRequestToPayResult Résultat contenant l'ID numérique FedaPay dans `$providerRef`.
     *
     * @throws MomoGatewayException Sur timeout réseau (`isTransient = true`) ou rejet HTTP.
     */
    public function requestToPay(
        string $referenceId,
        int $amount,
        string $payerPhone,
        string $currency = 'XOF',
        string $payerMessage = 'Paiement frais de scolarité',
    ): MomoRequestToPayResult {
        $country = (string) config('momo.country', 'bj');
        $mode = (string) config('momo.default_mode', 'mtn_open');
        $formattedPhone = '+'.ltrim(trim($payerPhone), '+');

        try {
            $transactionId = $this->createTransaction($referenceId, $amount, $currency, $payerMessage, $formattedPhone, $country);
            $paymentToken = $this->generateTransactionToken($transactionId);
            $this->triggerDirectPush($mode, $paymentToken, $formattedPhone, $country);
        } catch (ConnectionException $exception) {
            throw new MomoGatewayException(
                'Délai dépassé lors de l’appel à FedaPay.',
                0,
                $exception,
                isTransient: true,
            );
        }

        return new MomoRequestToPayResult(
            accepted: true,
            status: 'pending',
            providerRef: $transactionId,
        );
    }

    /**
     * @brief Consulte le statut d'une transaction FedaPay par son identifiant (`provider_ref`).
     *
     * Note US-18 : contrairement à MTN MoMo (qui utilise `uuid`), FedaPay attend
     * son identifiant numérique retourné dans `provider_ref` lors de `requestToPay`.
     *
     * @param  string  $referenceId  Identifiant numérique FedaPay (`provider_ref`).
     * @return MomoTransactionStatus Statut normalisé (`PENDING`, `SUCCESSFUL` ou `FAILED`).
     *
     * @throws MomoGatewayException En cas de timeout ou d'erreur API.
     */
    public function getTransactionStatus(string $referenceId): MomoTransactionStatus
    {
        try {
            $response = $this->httpClient()->get("/transactions/{$referenceId}");
        } catch (ConnectionException $exception) {
            throw new MomoGatewayException(
                'Impossible de joindre FedaPay pour vérifier le statut.',
                0,
                $exception,
                isTransient: true,
            );
        }

        if ($response->failed()) {
            throw new MomoGatewayException(
                message: sprintf('Échec vérification statut FedaPay (%d) : %s', $response->status(), $response->body()),
                isTransient: $this->isUncertainStatus($response->status()),
            );
        }

        $tx = $response->json('v1/transaction') ?? $response->json() ?? [];
        $rawStatus = strtolower((string) ($tx['status'] ?? 'pending'));

        $status = match ($rawStatus) {
            'approved', 'transferred' => MomoTransactionStatus::SUCCESSFUL,
            'declined', 'canceled', 'expired' => MomoTransactionStatus::FAILED,
            default => MomoTransactionStatus::PENDING,
        };

        return new MomoTransactionStatus(
            referenceId: (string) ($tx['custom_metadata']['payment_uuid'] ?? $referenceId),
            status: $status,
            providerRef: isset($tx['id']) ? (string) $tx['id'] : $referenceId,
            amount: isset($tx['amount']) ? (int) $tx['amount'] : null,
            currency: isset($tx['currency']['iso']) ? (string) $tx['currency']['iso'] : null,
            reason: $status === MomoTransactionStatus::FAILED ? $rawStatus : null,
        );
    }

    /**
     * @brief Vérifie l'en-tête `X-FEDAPAY-SIGNATURE` (`t=<timestamp>,v1=<hmac>`).
     *
     * La fenêtre de tolérance de 300 s bloque le rejeu d'un webhook intercepté.
     *
     * @param  string  $rawPayload  Corps brut de la requête HTTP.
     * @param  string  $signature  Valeur de l'en-tête `X-FEDAPAY-SIGNATURE`.
     * @return bool `true` si la signature et le timestamp sont valides.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool
    {
        $secret = (string) config('momo.webhook_secret', '');
        if ($secret === '' || $signature === '') {
            return false;
        }

        [$timestamp, $signatures] = $this->parseSignatureHeader($signature);
        if ($timestamp === null || ! ctype_digit($timestamp) || $signatures === []) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > self::SIGNATURE_TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawPayload}", $secret);

        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private function createTransaction(
        string $referenceId,
        int $amount,
        string $currency,
        string $payerMessage,
        string $formattedPhone,
        string $country,
    ): string {
        $payload = [
            'description' => $payerMessage,
            'amount' => $amount,
            'currency' => ['iso' => $currency],
            'custom_metadata' => ['payment_uuid' => $referenceId],
            'customer' => [
                'phone_number' => [
                    'number' => $formattedPhone,
                    'country' => $country,
                ],
            ],
        ];

        $callbackUrl = config('momo.callback_url');
        if (is_string($callbackUrl) && $callbackUrl !== '') {
            $payload['callback_url'] = $callbackUrl;
        }

        $response = $this->httpClient()->post('/transactions', $payload);
        if ($response->failed()) {
            throw new MomoGatewayException(
                message: sprintf('Erreur création transaction FedaPay (%d) : %s', $response->status(), $response->body()),
                isTransient: $this->isUncertainStatus($response->status()),
            );
        }

        $transaction = $response->json('v1/transaction') ?? $response->json();
        $transactionId = (string) ($transaction['id'] ?? '');
        if ($transactionId === '') {
            throw new MomoGatewayException(
                message: 'Réponse FedaPay sans identifiant de transaction.',
                isTransient: true,
            );
        }

        return $transactionId;
    }

    private function generateTransactionToken(string $transactionId): string
    {
        $response = $this->httpClient()->post("/transactions/{$transactionId}/token");
        if ($response->failed()) {
            throw new MomoGatewayException(
                message: sprintf('Erreur génération token FedaPay (%d) : %s', $response->status(), $response->body()),
                isTransient: $this->isUncertainStatus($response->status()),
            );
        }

        $token = (string) ($response->json('token') ?? '');
        if ($token === '') {
            throw new MomoGatewayException(
                message: 'Réponse FedaPay sans jeton de paiement.',
                isTransient: true,
            );
        }

        return $token;
    }

    private function triggerDirectPush(string $mode, string $paymentToken, string $formattedPhone, string $country): void
    {
        $response = $this->httpClient()->post("/transactions/{$mode}", [
            'token' => $paymentToken,
            'phone_number' => [
                'number' => $formattedPhone,
                'country' => $country,
            ],
        ]);

        if ($response->failed()) {
            throw new MomoGatewayException(
                message: sprintf('Erreur déclenchement Mobile Money FedaPay (%d) : %s', $response->status(), $response->body()),
                isTransient: $this->isUncertainStatus($response->status()),
            );
        }
    }

    private function isUncertainStatus(int $status): bool
    {
        return $status === 408 || $status === 429 || $status >= 500;
    }

    /**
     * @return array{0: ?string, 1: array<int, string>}
     */
    private function parseSignatureHeader(string $signature): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signature) as $part) {
            $segments = explode('=', trim($part), 2);
            if (count($segments) !== 2) {
                continue;
            }

            if ($segments[0] === 't') {
                $timestamp = $segments[1];
            } elseif ($segments[0] === 'v1') {
                $signatures[] = $segments[1];
            }
        }

        return [$timestamp, $signatures];
    }

    private function httpClient(): PendingRequest
    {
        $secretKey = (string) config('momo.secret_key', '');
        if ($secretKey === '') {
            throw new MomoGatewayException('FEDAPAY_SECRET_KEY est manquant pour la passerelle FedaPay.');
        }

        $configuredBaseUrl = config('momo.base_url');
        $baseUrl = rtrim(
            is_string($configuredBaseUrl) && $configuredBaseUrl !== ''
                ? $configuredBaseUrl
                : self::DEFAULT_SANDBOX_URL,
            '/'
        );

        return Http::baseUrl($baseUrl)
            ->withToken($secretKey)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('momo.timeout', 15));
    }
}
