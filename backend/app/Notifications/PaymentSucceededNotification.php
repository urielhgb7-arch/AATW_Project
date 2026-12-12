<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Notifications\Concerns\ResolvesChannels;
use App\Notifications\Concerns\TracksNotificationLogs;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirmation d'un paiement réussi (story US-29).
 *
 * Envoyée au parent dès que le paiement passe en "succeeded" : e-mail avec
 * le lien du reçu, plus une notification in-app. L'envoi part en file
 * d'attente pour ne jamais ralentir la confirmation du paiement.
 */
class PaymentSucceededNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use ResolvesChannels;
    use TracksNotificationLogs;

    public const TEMPLATE_KEY = 'payment_succeeded';

    public function __construct(public readonly Payment $payment) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $student = $this->studentName();

        return (new MailMessage)
            ->subject("Paiement reçu — {$student}")
            ->greeting('Bonjour '.$this->recipientName($notifiable).',')
            ->line('Nous confirmons la réception de votre paiement de '.Money::format($this->payment->amount).'.')
            ->line("Élève : {$student}")
            ->line('Référence : '.$this->payment->uuid)
            ->action('Voir le reçu', $this->receiptUrl())
            ->line('Merci de conserver ce message comme preuve de paiement.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => self::TEMPLATE_KEY,
            'payment_id' => $this->payment->id,
            'amount' => $this->payment->amount,
            'student' => $this->studentName(),
            'receipt_url' => $this->receiptUrl(),
        ];
    }

    /**
     * Lien du reçu côté frontend : la page est publique pour le parent
     * connecté, contrairement à l'ancienne URL de l'API (401 au clic).
     */
    public function receiptUrl(): string
    {
        $base = rtrim((string) config('notifications.frontend_url', 'http://localhost:5173'), '/');

        return $base.'/paiements/'.$this->payment->uuid;
    }

    private function studentName(): string
    {
        $this->payment->loadMissing('enrollment.student');
        $student = $this->payment->enrollment?->student;

        return $student
            ? trim($student->first_name.' '.$student->last_name)
            : 'votre enfant';
    }

    private function recipientName(object $notifiable): string
    {
        return (string) ($notifiable->name ?? $notifiable->full_name ?? '');
    }
}
