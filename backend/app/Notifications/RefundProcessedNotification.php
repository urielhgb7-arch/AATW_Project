<?php

namespace App\Notifications;

use App\Models\Refund;
use App\Notifications\Concerns\ResolvesChannels;
use App\Notifications\Concerns\TracksNotificationLogs;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirmation d'un remboursement traité (story US-29).
 *
 * Le circuit de remboursement se termine par le statut "processed" : le
 * parent reçoit alors le montant rendu et, si elle existe, la référence du
 * transfert opérateur.
 */
class RefundProcessedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use ResolvesChannels;
    use TracksNotificationLogs;

    public const TEMPLATE_KEY = 'refund_processed';

    public function __construct(public readonly Refund $refund) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $student = $this->studentName();
        $message = (new MailMessage)
            ->subject("Remboursement effectué — {$student}")
            ->greeting('Bonjour '.$this->recipientName($notifiable).',')
            ->line('Un remboursement de '.Money::format($this->refund->amount)." a été traité pour {$student}.")
            ->line('Motif : '.$this->refund->reason);

        if (filled($this->refund->provider_ref)) {
            $message->line('Référence du transfert : '.$this->refund->provider_ref);
        }

        return $message
            ->action('Voir mes paiements', rtrim((string) config('notifications.frontend_url', 'http://localhost:5173'), '/').'/parent')
            ->line('Selon votre opérateur, le délai de réception peut aller de quelques minutes à 48 heures.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => self::TEMPLATE_KEY,
            'refund_id' => $this->refund->id,
            'payment_id' => $this->refund->payment_id,
            'amount' => $this->refund->amount,
            'student' => $this->studentName(),
        ];
    }

    private function studentName(): string
    {
        $this->refund->loadMissing('payment.enrollment.student');
        $student = $this->refund->payment?->enrollment?->student;

        return $student
            ? trim($student->first_name.' '.$student->last_name)
            : 'votre enfant';
    }

    private function recipientName(object $notifiable): string
    {
        return (string) ($notifiable->name ?? $notifiable->full_name ?? '');
    }
}
