<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Vérifie le socle de l'API : préfixe /api/v1, réponses JSON, garde Sanctum.
 * Aucun accès base de données.
 */
class ApiSkeletonTest extends TestCase
{
    public function test_l_api_repond_sous_le_prefixe_v1(): void
    {
        $this->getJson('/api/v1/ping')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_une_route_inconnue_de_l_api_renvoie_du_json(): void
    {
        $this->get('/api/v1/route-inexistante')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_une_route_protegee_renvoie_401_en_json_sans_jeton(): void
    {
        Route::middleware(['api', 'auth:sanctum'])
            ->get('/api/v1/_test-protege', fn () => 'ok');

        $this->get('/api/v1/_test-protege')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Non authentifié.']);
    }
}
