<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Tests de la story US-39 : historique des notifications.
 *
 * On vérifie la route du contrat (`GET /api/v1/notification-logs`), les droits
 * (admin et comptable seulement), la forme de la réponse (`guardian_name` à
 * plat) et les filtres : parent, canal, période, pagination.
 */
class NotificationLogListTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_sees_every_log_newest_first(): void
    {
        $this->actingAsRole('admin');

        $first = $this->logFor(Guardian::factory()->create());
        $second = $this->logFor(Guardian::factory()->create());

        $this->getJson('/api/v1/notification-logs')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonStructure([
                'data' => [[
                    'id', 'guardian_name', 'template_key', 'channel', 'status', 'sent_at', 'error',
                ]],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonMissingPath('data.0.guardian');
    }

    public function test_an_accountant_sees_every_log(): void
    {
        $this->actingAsRole('accountant');

        $this->logFor(Guardian::factory()->create());
        $this->logFor(Guardian::factory()->create());

        $this->getJson('/api/v1/notification-logs')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_the_secretariat_is_not_allowed(): void
    {
        $this->actingAsRole('secretary');

        $this->getJson('/api/v1/notification-logs')->assertForbidden();
    }

    public function test_a_parent_is_not_allowed(): void
    {
        $this->actingAsRole('guardian');

        $this->getJson('/api/v1/notification-logs')->assertForbidden();
    }

    public function test_an_anonymous_request_is_rejected(): void
    {
        $this->getJson('/api/v1/notification-logs')->assertUnauthorized();
    }

    public function test_the_guardian_name_is_exposed(): void
    {
        $this->actingAsRole('admin');

        $guardian = Guardian::factory()->create(['full_name' => 'Awa Diallo']);
        $this->logFor($guardian);

        $this->getJson('/api/v1/notification-logs')
            ->assertOk()
            ->assertJsonPath('data.0.guardian_name', 'Awa Diallo');
    }

    public function test_logs_can_be_filtered_by_guardian_channel_and_period(): void
    {
        $this->actingAsRole('admin');

        $guardian = Guardian::factory()->create();
        $other = Guardian::factory()->create();

        $email = $this->logFor($guardian, ['channel' => 'email', 'status' => 'sent']);
        $this->logFor($guardian, ['channel' => 'in_app', 'status' => 'queued']);
        $this->logFor($other, ['channel' => 'email', 'status' => 'failed']);

        $this->getJson('/api/v1/notification-logs?guardian_id='.$guardian->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/notification-logs?channel=email')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/notification-logs?channel=email&guardian_id='.$guardian->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $email->id);

        $this->getJson('/api/v1/notification-logs?from='.now()->toDateString())
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/v1/notification-logs?to='.now()->subDay()->toDateString())
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_an_invalid_channel_is_rejected(): void
    {
        $this->actingAsRole('admin');

        $this->getJson('/api/v1/notification-logs?channel=pigeon')
            ->assertStatus(422)
            ->assertJsonValidationErrors('channel');
    }

    public function test_the_list_is_paginated(): void
    {
        $this->actingAsRole('admin');

        $guardian = Guardian::factory()->create();
        foreach (range(1, 3) as $ignored) {
            $this->logFor($guardian);
        }

        $this->getJson('/api/v1/notification-logs?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        Sanctum::actingAs($user);

        return $user;
    }

    private function logFor(Guardian $guardian, array $attributes = []): NotificationLog
    {
        return NotificationLog::create(array_merge([
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'channel' => 'email',
            'status' => 'sent',
            'sent_at' => now(),
        ], $attributes));
    }
}
