<?php

namespace App\Services\MobileMoney;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;

/**
 * @brief Résout l'adaptateur Mobile Money actif selon `config('momo.driver')` et l'environnement (US-28).
 *
 * Règle de sûreté : tout repli sur `FakeMomoGateway` est strictement interdit hors `local`/`testing`.
 */
final class MomoGatewayResolver
{
    /**
     * @brief Retourne l'instance `MobileMoneyGateway` configurée ou lève une exception hors `local`/`testing`.
     *
     * @param  Application  $app  Conteneur Laravel courant.
     * @return MobileMoneyGateway Adaptateur prêt à l'emploi.
     *
     * @throws MomoGatewayException Si le driver est invalide ou si des clés manquent hors `local`/`testing`.
     */
    public function resolve(Application $app): MobileMoneyGateway
    {
        $driver = (string) config('momo.driver', 'fake');

        if ($driver === 'fake') {
            return $this->makeFakeGateway(
                $app,
                'Le driver Mobile Money "fake" est autorisé uniquement en local et testing.'
            );
        }

        if ($driver === 'fedapay') {
            return $this->hasFedaPayCredentials()
                ? $app->make(FedaPayGateway::class)
                : $this->makeFakeGateway($app, 'Clé FedaPay absente : impossible de démarrer hors local/testing.');
        }

        if (in_array($driver, ['mtn_sandbox', 'sandbox'], true)) {
            return $this->hasMtnSandboxCredentials()
                ? $app->make(MtnMomoSandboxGateway::class)
                : $this->makeFakeGateway($app, 'Clés MoMo sandbox absentes : impossible de démarrer hors local/testing.');
        }

        throw new MomoGatewayException("Driver Mobile Money inconnu ou non supporté : {$driver}");
    }

    private function makeFakeGateway(Application $app, string $nonLocalMessage): MobileMoneyGateway
    {
        if (! $app->environment(['local', 'testing'])) {
            throw new MomoGatewayException($nonLocalMessage);
        }

        if (config('momo.driver') !== 'fake') {
            Log::warning('Clés sandbox absentes : repli sur FakeMomoGateway (local/testing uniquement).', [
                'driver' => config('momo.driver'),
            ]);
        }

        return $app->make(FakeMomoGateway::class);
    }

    private function hasFedaPayCredentials(): bool
    {
        $secretKey = config('momo.secret_key');

        return is_string($secretKey) && trim($secretKey) !== '';
    }

    private function hasMtnSandboxCredentials(): bool
    {
        foreach (['base_url', 'api_user', 'api_key', 'subscription_key'] as $key) {
            $value = config("momo.{$key}");
            if (! is_string($value) || trim($value) === '') {
                return false;
            }
        }

        return true;
    }
}
