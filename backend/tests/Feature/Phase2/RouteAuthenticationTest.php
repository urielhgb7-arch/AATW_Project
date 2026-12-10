<?php

namespace Tests\Feature\Phase2;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * US-22 : aucune route de l'API n'est joignable sans jeton Sanctum.
 * Critères : toute route /api/v1 sauf ping, webhook et connexion, présente ou future, porte auth:sanctum
 * et répond 401 sans jeton. La connexion (US-03) est publique par nature, mais limitée en débit.
 */
class RouteAuthenticationTest extends TestCase
{
    public function test_every_api_route_except_public_ones_requires_a_sanctum_token(): void
    {
        // Le webhook se vérifie par signature (US-18), le ping est le contrôle de vie de la CI,
        // la connexion (US-03) délivre le jeton : elle ne peut pas l'exiger.
        $public = ['api/v1/ping', 'api/v1/webhooks/momo', 'api/v1/auth/login'];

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

    public function test_the_public_login_route_is_rate_limited(): void
    {
        $login = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($route) => $route->uri() === 'api/v1/auth/login' && in_array('POST', $route->methods(), true));

        $this->assertNotNull($login, 'La route POST /api/v1/auth/login doit exister.');
        $this->assertNotContains('auth:sanctum', $login->gatherMiddleware());
        $this->assertContains('throttle:login', $login->gatherMiddleware());
    }
}
