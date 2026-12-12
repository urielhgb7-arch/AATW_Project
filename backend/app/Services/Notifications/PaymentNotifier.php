<?php

namespace App\Services\Notifications;

use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Refund;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Notifications\RefundProcessedNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Throwable;

/**
 * Envoi des notifications liées à l'argent (story US-29).
 *
 * Point d'entrée unique appelé par les services de paiement et de
 * remboursement :
 * - paiement réussi   → PaymentSucceededNotification ;
 * - paiement échoué   → PaymentFailedNotification ;
 * - remboursement     → RefundProcessedNotification.
 *
 * Le parent payeur est servi en premier. Chaque tentative est journalisée
 * dans notification_logs dès la mise en file (`queued`), puis passée à
 * `sent` ou `failed` par les événements de Laravel.
 */
class PaymentNotifier
{
    public function __construct(
        private readonly NotificationLogger $logger,
    ) {}

    public function paymentSucceeded(Payment $payment): void
    {
        $this->notifyGuardians(
            $payment,
            new PaymentSucceededNotification($payment),
            PaymentSucceededNotification::TEMPLATE_KEY,
        );
    }

    public function paymentFailed(Payment $payment): void
    {
        $this->notifyGuardians(
            $payment,
            new PaymentFailedNotification($payment),
            PaymentFailedNotification::TEMPLATE_KEY,
        );
    }

    public function refundProcessed(Refund $refund): void
    {
        $refund->loadMissing('payment.enrollment.student.guardians');

        if (! $refund->payment) {
            return;
        }

        $this->notifyGuardians(
            $refund->payment,
            new RefundProcessedNotification($refund),
            RefundProcessedNotification::TEMPLATE_KEY,
        );
    }

    private function notifyGuardians(Payment $payment, Notification $notification, string $templateKey): void
    {
        $payment->loadMissing('enrollment.student.guardians');

        /** @var Collection<int, Guardian> $guardians */
        $guardians = $payment->enrollment?->student?->guardians ?? collect();

        if ($guardians->isEmpty()) {
            return;
        }

        $guardians
            ->sortByDesc(fn (Guardian $guardian) => (bool) ($guardian->pivot->is_payer ?? false))
            ->each(fn (Guardian $guardian) => $this->sendToGuardian($guardian, $notification, $templateKey));
    }

    private function sendToGuardian(Guardian $guardian, Notification $notification, string $templateKey): void
    {
        $user = $guardian->user;
        $email = $guardian->email;

        if (! $user && ! $guardian->email_notifications) {
            return;
        }

        if (! $user && blank($email)) {
            $this->logger->failed(
                $guardian,
                $templateKey,
                NotificationLogger::CHANNEL_EMAIL,
                'Aucun e-mail ni compte utilisateur pour ce parent.',
            );

            return;
        }

        // Une notification par parent : le suivi du journal ne doit pas être
        // partagé entre plusieurs destinataires.
        $queued = (clone $notification)->forGuardian($guardian->id, (bool) $guardian->email_notifications);

        $emailLog = null;
        if ($guardian->email_notifications) {
            $emailLog = $this->logger->queued($guardian, $templateKey, NotificationLogger::CHANNEL_EMAIL);
            $queued->trackLog('mail', $emailLog->id);
        }

        $inAppLog = null;

        try {
            if ($user) {
                // Le compte parent reçoit l'e-mail et la notification in-app.
                $inAppLog = $this->logger->queued($guardian, $templateKey, NotificationLogger::CHANNEL_IN_APP);
                $queued->trackLog('database', $inAppLog->id);

                $user->notify($queued);

                return;
            }

            // Parent sans compte : e-mail à la volée, pas de notification in-app.
            NotificationFacade::route('mail', $email)->notify($queued);
        } catch (Throwable $exception) {
            // File synchrone ou erreur avant mise en file : on solde les
            // journaux encore en attente. Les événements Laravel ont déjà
            // traité le canal fautif, on ne réécrit pas son résultat.
            foreach (array_filter([$emailLog, $inAppLog]) as $log) {
                if ($log->fresh()?->status === NotificationLogger::STATUS_QUEUED) {
                    $this->logger->markFailed($log, $exception->getMessage());
                }
            }

            report($exception);
        }
    }
}
