<?php

namespace App\Services\MobileMoney;

/**
 * @brief Contrat d'abstraction de la passerelle Mobile Money (US-05).
 *
 * Isole le domaine métier de l'opérateur concret (passerelle simulée,
 * agrégateur FedaPay ou API MTN MoMo) derrière une interface unique.
 */
interface MobileMoneyGateway
{
    /**
     * @brief Envoie une demande « request to pay » à l'opérateur.
     *
     * @param  string  $referenceId  UUID unique du paiement côté application.
     * @param  int  $amount  Montant entier en plus petite unité (FCFA/XOF).
     * @param  string  $payerPhone  Numéro Mobile Money du payeur.
     * @param  string  $currency  Code devise ISO 4217 (par défaut XOF).
     * @param  string  $payerMessage  Libellé affiché sur le téléphone du payeur.
     * @return MomoRequestToPayResult Résultat immédiat de soumission.
     *
     * @throws MomoGatewayException En cas d'indisponibilité ou de rejet technique.
     */
    public function requestToPay(
        string $referenceId,
        int $amount,
        string $payerPhone,
        string $currency = 'XOF',
        string $payerMessage = 'Paiement frais de scolarité',
    ): MomoRequestToPayResult;

    /**
     * @brief Interroge l'opérateur pour connaître le statut courant d'une transaction.
     *
     * @param  string  $referenceId  Référence transaction (UUID ou `provider_ref` selon l'adaptateur).
     * @return MomoTransactionStatus Statut normalisé (`PENDING`, `SUCCESSFUL` ou `FAILED`).
     *
     * @throws MomoGatewayException En cas d'erreur de communication.
     */
    public function getTransactionStatus(string $referenceId): MomoTransactionStatus;

    /**
     * @brief Vérifie la signature cryptographique du webhook envoyé par l'opérateur.
     *
     * @param  string  $rawPayload  Corps brut de la requête HTTP entrante.
     * @param  string  $signature  Valeur de l'en-tête de signature fourni par l'opérateur.
     * @return bool `true` si la signature est authentique et valide, `false` sinon.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool;
}
