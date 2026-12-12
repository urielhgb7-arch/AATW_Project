<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class GuardianActivationNotification extends Notification
{
    public function __construct(private readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Activation de votre compte parent')
            ->line('Un compte parent a été créé pour vous. Ce lien expire dans 24 heures et ne peut être utilisé qu’une fois.')
            ->action('Activer mon compte', $this->url)
            ->line('Si cette demande vous est inconnue, contactez l’établissement.');
    }
}
