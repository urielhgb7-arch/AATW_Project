<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Log;

/**
 * Passerelle SMS de développement (story US-06).
 *
 * N'envoie rien : elle écrit le message dans les logs Laravel pour que
 * l'équipe puisse vérifier le contenu, le destinataire et l'heure d'envoi
 * sans consommer de crédit SMS ni dépendre d'un opérateur.
 */
class LogSmsGateway implements SmsGateway
{
    public function send(string $to, string $message): void
    {
        $to = trim($to);

        if ($to === '') {
            throw new SmsGatewayException('Le numéro du destinataire est vide.');
        }

        if (trim($message) === '') {
            throw new SmsGatewayException('Le message SMS est vide.');
        }

        Log::info('SMS simulé (driver log)', [
            'to' => $to,
            'from' => (string) config('notifications.sms.from', 'SCOLARITE'),
            'message' => $message,
            'chars' => mb_strlen($message),
        ]);
    }
}
