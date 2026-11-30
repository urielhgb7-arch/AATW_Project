<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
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
    }
}
