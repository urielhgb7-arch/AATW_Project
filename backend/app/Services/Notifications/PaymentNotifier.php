<?php

namespace App\Services\Notifications;

use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Refund;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Notifications\RefundProcessedNotification;
use Illuminate\Notifications\Notification;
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
 * dans notification_logs, que l'envoi réussisse ou non.
 */
class PaymentNotifier
{
    public function __construct(
        private readonly NotificationLogger $logger,
    ) {
    }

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

        /** @var \Illuminate\Support\Collection<int, Guardian> $guardians */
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

        if (! $user && blank($email)) {
            $this->logger->failed(
                $guardian,
                $templateKey,
                NotificationLogger::CHANNEL_MAIL,
                'Aucun e-mail ni compte utilisateur pour ce parent.',
            );

            return;
        }

        try {
            if ($user) {
                // Le compte parent reçoit l'e-mail et la notification in-app.
                $user->notify($notification);

                $this->logger->sent($guardian, $templateKey, NotificationLogger::CHANNEL_MAIL);
                $this->logger->sent($guardian, $templateKey, NotificationLogger::CHANNEL_IN_APP);

                return;
            }

            // Parent sans compte : e-mail à la volée, pas de notification in-app.
            NotificationFacade::route('mail', $email)->notify($notification);

            $this->logger->sent($guardian, $templateKey, NotificationLogger::CHANNEL_MAIL);
        } catch (Throwable $exception) {
            $this->logger->failed(
                $guardian,
                $templateKey,
                NotificationLogger::CHANNEL_MAIL,
                $exception->getMessage(),
            );

            report($exception);
        }
    }
}
