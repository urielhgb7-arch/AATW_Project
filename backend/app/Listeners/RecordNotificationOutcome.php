<?php

namespace App\Listeners;

use App\Models\NotificationLog;
use App\Services\Notifications\NotificationLogger;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Throwable;

/**
 * Clôture du journal des notifications (story US-29).
 *
 * Une notification part en file d'attente : son journal est d'abord créé en
 * statut `queued`. Laravel émet ensuite `NotificationSent` ou
 * `NotificationFailed` pour chaque canal ; ce listener retrouve la ligne
 * grâce à l'identifiant mémorisé sur la notification et la met à jour.
 */
class RecordNotificationOutcome
{
    public function __construct(
        private readonly NotificationLogger $logger,
    ) {}

    public function sent(NotificationSent $event): void
    {
        $log = $this->logFor($event->notification, $event->channel);

        if ($log) {
            $this->logger->markSent($log);
        }
    }

    public function failed(NotificationFailed $event): void
    {
        $log = $this->logFor($event->notification, $event->channel);

        if ($log) {
            $exception = $event->data['exception'] ?? null;

            $this->logger->markFailed(
                $log,
                $exception instanceof Throwable
                    ? $exception->getMessage()
                    : 'Échec d’envoi sans message.',
            );
        }
    }

    /**
     * Retrouve le journal associé au canal d'envoi, s'il existe.
     */
    private function logFor(object $notification, string $channel): ?NotificationLog
    {
        $ids = $notification->notificationLogIds ?? null;

        if (! is_array($ids)) {
            return null;
        }

        $id = $ids[$channel] ?? null;

        return is_numeric($id) ? NotificationLog::find((int) $id) : null;
    }
}
