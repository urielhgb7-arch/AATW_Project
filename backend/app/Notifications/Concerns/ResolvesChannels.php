<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\AnonymousNotifiable;

/**
 * Choix des canaux d'une notification (story US-29).
 *
 * Un parent qui possède un compte reçoit l'e-mail et la notification
 * in-app. Un parent joint uniquement par e-mail (destinataire à la volée)
 * ne peut pas recevoir de notification en base : on ne garde que le mail.
 */
trait ResolvesChannels
{
    /**
     * @return array<int, string>
     */
    protected function channelsFor(object $notifiable): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        return ['mail', 'database'];
    }
}
