<?php

namespace App\Providers;

use App\Services\Notifications\LogSmsGateway;
use App\Services\Notifications\SmsGateway;
use App\Services\Notifications\SmsGatewayException;
use Illuminate\Support\ServiceProvider;

/**
 * Enregistrement de la passerelle SMS (story US-06).
 *
 * Le driver est choisi par la variable SMS_DRIVER :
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
}
