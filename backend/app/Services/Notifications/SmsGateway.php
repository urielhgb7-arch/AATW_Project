<?php

namespace App\Services\Notifications;

/**
 * Contrat d'envoi de SMS (story US-06).
 *
 * Isole le reste de l'application du fournisseur réel : en développement,
 * l'implémentation écrit dans les logs ; en production, elle appellera
 * l'API de l'opérateur sans que le code métier change.
 */
interface SmsGateway
{
    /**
     * Envoie un SMS au numéro indiqué.
     *
     * @param  string  $to  Numéro au format international, par exemple +22990000000.
     * @param  string  $message  Texte du message (160 caractères recommandés).
     *
     * @throws SmsGatewayException si l'envoi échoue.
     */
    public function send(string $to, string $message): void;
}
