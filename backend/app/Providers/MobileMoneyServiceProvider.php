<?php

namespace App\Providers;

use App\Services\MobileMoney\FakeMomoGateway;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayException;
use Illuminate\Support\ServiceProvider;

/**
 * @brief Enregistre la passerelle Mobile Money active selon `config('momo.driver')`.
 */
class MobileMoneyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MobileMoneyGateway::class, function ($app) {
            $driver = (string) config('momo.driver', 'fake');

            // Garde-fou : interdit toute simulation en recette/production.
            if ($driver === 'fake') {
                if (! $app->environment(['local', 'testing'])) {
                    throw new MomoGatewayException(
                        "Le driver Mobile Money 'fake' est autorisé uniquement en local et testing."
                    );
                }

                return $app->make(FakeMomoGateway::class);
            }

            $class = match ($driver) {
                'fedapay' => 'App\\Services\\MobileMoney\\FedaPayGateway',
                'mtn_sandbox', 'sandbox' => 'App\\Services\\MobileMoney\\MtnMomoSandboxGateway',
                default => throw new MomoGatewayException("Driver Mobile Money inconnu : {$driver}"),
            };

            if (! class_exists($class)) {
                throw new MomoGatewayException(
                    "Aucune implémentation disponible pour le driver '{$driver}' ({$class})."
                );
            }

            return $app->make($class);
        });
    }
}
