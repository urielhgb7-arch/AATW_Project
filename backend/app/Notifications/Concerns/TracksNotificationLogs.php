<?php

namespace App\Notifications\Concerns;

/**
 * Corrélation entre une notification et ses lignes de journal (story US-29).
 *
 * Une notification est mise en file d'attente : au moment de l'envoi, on ne
 * connaît pas encore le résultat. On mémorise donc l'identifiant du journal
 * par canal d'envoi (`mail`, `database`), puis les événements
 * `NotificationSent` / `NotificationFailed` mettent la ligne à jour.
 */
trait TracksNotificationLogs
{
    /**
     * Identifiants des journaux, indexés par nom de canal Laravel.
     *
     * @var array<string, int>
     */
    public array $notificationLogIds = [];

    /**
     * Associe un journal à un canal d'envoi.
     */
    public function trackLog(string $channel, int $logId): static
    {
        $this->notificationLogIds[$channel] = $logId;

        return $this;
    }
}
