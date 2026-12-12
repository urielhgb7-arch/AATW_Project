<?php

namespace App\Providers;

use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayResolver;
use Illuminate\Support\ServiceProvider;

/**
 * @brief Enregistre la passerelle Mobile Money active via `MomoGatewayResolver`.
 */
class MobileMoneyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            MobileMoneyGateway::class,
            fn ($app) => (new MomoGatewayResolver)->resolve($app)
        );
    }
}
