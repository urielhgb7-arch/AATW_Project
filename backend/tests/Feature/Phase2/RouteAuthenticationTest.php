<?php

namespace Tests\Feature\Phase2;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * US-22 : aucune route de l'API n'est joignable sans jeton Sanctum.
 * Critères : toute route /api/v1 sauf ping et webhook, présente ou future, porte auth:sanctum
 * et répond 401 sans jeton.
 */
class RouteAuthenticationTest extends TestCase
{
    public function test_every_api_route_except_public_ones_requires_a_sanctum_token(): void
    {
        // Le webhook se vérifie par signature (US-18), le ping est le contrôle de vie de la CI.
        $public = ['api/v1/ping', 'api/v1/webhooks/momo'];

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && ! in_array($route->uri(), $public, true));

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), $route->uri());

            $method = collect($route->methods())->first(fn ($method) => $method !== 'HEAD');
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());

            $this->json($method, $uri)->assertUnauthorized();
        }
    }
}
