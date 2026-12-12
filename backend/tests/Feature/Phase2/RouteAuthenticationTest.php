<?php

namespace Tests\Feature\Phase2;

use Illuminate\Routing\Route as ApiRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * US-22 : aucune route de l'API n'est joignable sans jeton Sanctum.
 * Critères : toute route /api/v1 sauf ping, webhook, connexion et activation parent, présente ou future, porte auth:sanctum
 * et répond 401 sans jeton. La connexion (US-03) est publique par nature, mais limitée en débit.
 */
class RouteAuthenticationTest extends TestCase
{
    public function test_every_api_route_except_public_ones_requires_a_sanctum_token(): void
    {
        // Le webhook se vérifie par signature (US-18), le ping est le contrôle de vie de la CI,
        // la connexion (US-03) délivre le jeton : elle ne peut pas l'exiger.
        $public = ['api/v1/ping', 'api/v1/webhooks/momo', 'api/v1/auth/login', 'api/v1/auth/guardian-activation'];

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && ! in_array($route->uri(), $public, true));

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), $route->uri());

            $method = collect($route->methods())->first(fn ($method) => $method !== 'HEAD');
            $uri = '/'.$this->sampleUri($route);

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

    public function test_guardian_activation_is_public_but_rate_limited(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($route) => $route->uri() === 'api/v1/auth/guardian-activation' && in_array('POST', $route->methods(), true));
        $this->assertNotNull($route);
        $this->assertNotContains('auth:sanctum', $route->gatherMiddleware());
        $this->assertContains('throttle:guardian-activation', $route->gatherMiddleware());
    }

    /**
     * Remplace chaque paramètre par une valeur qui respecte la contrainte de la route
     * (ex. whereUuid sur /payments/{uuid}) : sinon la route n'est pas trouvée (404) avant l'auth.
     */
    private function sampleUri(ApiRoute $route): string
    {
        $candidates = ['1', '00000000-0000-4000-8000-000000000001', 'demo'];

        return preg_replace_callback('/\{([^}?]+)\??\}/', function (array $match) use ($route, $candidates): string {
            $pattern = $route->wheres[$match[1]] ?? null;

            if ($pattern === null) {
                return '1';
            }

            foreach ($candidates as $candidate) {
                if (preg_match('#^(?:'.$pattern.')$#u', $candidate) === 1) {
                    return $candidate;
                }
            }

            $this->fail("Aucune valeur d'exemple ne respecte la contrainte de {$match[1]} sur {$route->uri()}.");
        }, $route->uri());
    }
}
