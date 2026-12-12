<?php

namespace App\Providers;

use App\Listeners\RecordNotificationOutcome;
use App\Services\Notifications\LogSmsGateway;
use App\Services\Notifications\SmsGateway;
use App\Services\Notifications\SmsGatewayException;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Enregistrement de la passerelle SMS (story US-06) et du suivi du journal
 * des notifications (story US-29).
 *
 * Le driver SMS est choisi par la variable SMS_DRIVER :
 * - log  : écrit dans les logs (développement, recette) ;
 * - http : fournisseur réel, à brancher quand le contrat sera connu.
 */
class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SmsGateway::class, function ($app) {
            $driver = (string) config('notifications.sms.driver', 'log');

            return match ($driver) {
                'log' => $app->make(LogSmsGateway::class),
                'http' => throw new SmsGatewayException(
                    'Le driver SMS "http" n’est pas encore implémenté. Utilisez SMS_DRIVER=log.'
                ),
                default => throw new SmsGatewayException("Driver SMS inconnu : {$driver}"),
            };
        });
    }

    public function boot(): void
    {
        Event::listen(NotificationSent::class, [RecordNotificationOutcome::class, 'sent']);
        Event::listen(NotificationFailed::class, [RecordNotificationOutcome::class, 'failed']);
    }
}
