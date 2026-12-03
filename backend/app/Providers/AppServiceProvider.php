<?php

namespace App\Providers;

use App\Models\Payment;
use App\Observers\AuditObserver;
use App\Policies\PaymentPolicy;
use App\Support\AuditSubjects;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
    }
}
