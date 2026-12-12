<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_role_protected_route_returns_401_without_token(): void
    {
        $response = $this->getJson('/api/v1/role-access-check');

        $response->assertStatus(401);
    }

    public function test_role_protected_route_returns_403_with_wrong_role(): void
    {
        $guardian = User::factory()->create();
        $guardian->assignRole('guardian');

        $response = $this->actingAs($guardian, 'sanctum')->getJson('/api/v1/role-access-check');

        $response->assertStatus(403);
    }

    public function test_role_protected_route_returns_200_with_admin_role(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/role-access-check');

        $response->assertOk()
            ->assertJson(['status' => 'ok']);
    }
}
