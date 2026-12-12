<?php

namespace App\Providers;

use App\Models\Payment;
use App\Observers\AuditObserver;
use App\Policies\PaymentPolicy;
use App\Support\AuditSubjects;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Le contrat OpenAPI décrit des objets sans enveloppe « data » :
        // une ressource unique est renvoyée telle quelle.
        JsonResource::withoutWrapping();

        // US-27 : toute opération sur l'argent est tracée dans audit_logs.
        foreach (AuditSubjects::models() as $model) {
            $model::observe(AuditObserver::class);
        }

        Gate::policy(Payment::class, PaymentPolicy::class);

        $this->configureLoginRateLimiter();
        RateLimiter::for('guardian-activation', fn (Request $request) => Limit::perMinute(5)->by($request->path().'|'.$request->ip()));
    }

    /**
     * US-03 : limiteur nommé `login`, utilisé par le middleware `throttle:login` de POST /auth/login.
     * 5 tentatives par minute et par couple e-mail + IP ; au-delà, réponse 429.
     *
     * Chaque tentative compte, réussie ou non : le compteur augmente avant le traitement,
     * ce qui empêche une rafale de requêtes simultanées de dépasser la limite.
     */
    private function configureLoginRateLimiter(): void
    {
        RateLimiter::for('login', function (Request $request) {
            // La validation n'a pas encore eu lieu : l'e-mail peut être un tableau, un nombre...
            $email = $request->input('email');
            // Mise en minuscules : changer la casse de l'e-mail ne doit pas donner un nouveau compteur.
            $identifier = is_string($email) ? Str::lower($email) : '';

            return Limit::perMinute(5)
                ->by($identifier.'|'.$request->ip())
                ->response(fn (Request $request, array $headers) => response()->json([
                    'message' => 'Trop de tentatives de connexion. Réessayez dans une minute.',
                ], 429, $headers));
        });
    }
}
