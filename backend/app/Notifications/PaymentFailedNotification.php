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
 * Information d'un paiement échoué (story US-29).
 *
 * Le parent doit savoir qu'aucun montant n'a été débité et qu'il peut
 * réessayer : c'est ce qui évite les appels à l'école.
 */
class PaymentFailedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use ResolvesChannels;
    use TracksNotificationLogs;

    public const TEMPLATE_KEY = 'payment_failed';

    public function __construct(public readonly Payment $payment) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $student = $this->studentName();

        return (new MailMessage)
            ->subject("Paiement non abouti — {$student}")
            ->greeting('Bonjour '.$this->recipientName($notifiable).',')
            ->line('Votre paiement de '.Money::format($this->payment->amount)." pour {$student} n'a pas abouti.")
            ->line("Aucun montant n'a été débité de votre compte.")
            ->line('Vous pouvez réessayer depuis votre espace parent, ou vous rapprocher du secrétariat.')
            ->action('Réessayer', rtrim((string) config('notifications.frontend_url', 'http://localhost:5173'), '/').'/parent')
            ->line("Si le problème persiste, contactez l'établissement.");
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => self::TEMPLATE_KEY,
            'payment_id' => $this->payment->id,
            'amount' => $this->payment->amount,
            'student' => $this->studentName(),
        ];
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
