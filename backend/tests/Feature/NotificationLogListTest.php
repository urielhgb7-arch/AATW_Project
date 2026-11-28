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
 * On vérifie les droits (admin, comptable, parent, secrétariat), les filtres
 * et la pagination de GET /api/v1/notifications.
 */
class NotificationLogListTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_sees_every_log_newest_first(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $first = $this->logFor(Guardian::factory()->create());
        $second = $this->logFor(Guardian::factory()->create());

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonStructure([
                'data' => [[
                    'id', 'template_key', 'channel', 'status', 'sent_at', 'error', 'created_at',
                    'guardian' => ['id', 'full_name', 'email', 'phone_momo'],
                ]],
                'meta' => ['current_page', 'per_page', 'total'],
            ]);
    }

    public function test_an_accountant_sees_every_log(): void
    {
        $accountant = User::factory()->create(['role' => 'accountant']);

        $this->logFor(Guardian::factory()->create());
        $this->logFor(Guardian::factory()->create());

        Sanctum::actingAs($accountant);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_a_parent_only_sees_the_logs_of_their_own_guardian_record(): void
    {
        $parent = User::factory()->create(['role' => 'guardian']);
        $otherParent = User::factory()->create(['role' => 'guardian']);

        $ownGuardian = Guardian::factory()->create(['user_id' => $parent->id]);
        $otherGuardian = Guardian::factory()->create(['user_id' => $otherParent->id]);

        $ownLog = $this->logFor($ownGuardian);
        $this->logFor($otherGuardian);

        Sanctum::actingAs($parent);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownLog->id);
    }

    public function test_a_parent_cannot_filter_on_another_guardian(): void
    {
        $parent = User::factory()->create(['role' => 'guardian']);
        $otherGuardian = Guardian::factory()->create();

        $this->logFor(Guardian::factory()->create(['user_id' => $parent->id]));
        $this->logFor($otherGuardian);

        Sanctum::actingAs($parent);

        $this->getJson('/api/v1/notifications?guardian_id='.$otherGuardian->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_the_secretariat_is_not_allowed(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'secretary']));

        $this->getJson('/api/v1/notifications')->assertForbidden();
    }

    public function test_logs_can_be_filtered_by_channel_status_and_template(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $guardian = Guardian::factory()->create();

        $this->logFor($guardian, ['channel' => 'email', 'status' => 'sent', 'template_key' => 'payment_succeeded']);
        $this->logFor($guardian, ['channel' => 'in_app', 'status' => 'sent', 'template_key' => 'payment_succeeded']);
        $this->logFor($guardian, ['channel' => 'email', 'status' => 'failed', 'template_key' => 'payment_failed']);

        $this->getJson('/api/v1/notifications?channel=email')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/notifications?channel=email&status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.template_key', 'payment_failed');

        $this->getJson('/api/v1/notifications?template_key=payment_succeeded')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_logs_can_be_searched_by_guardian_name(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $diallo = Guardian::factory()->create(['full_name' => 'Awa Diallo']);
        $kone = Guardian::factory()->create(['full_name' => 'Moussa Koné']);

        $this->logFor($diallo);
        $this->logFor($kone);

        $this->getJson('/api/v1/notifications?q=diallo')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.guardian.full_name', 'Awa Diallo');
    }

    public function test_the_list_is_paginated(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $guardian = Guardian::factory()->create();
        foreach (range(1, 3) as $ignored) {
            $this->logFor($guardian);
        }

        $this->getJson('/api/v1/notifications?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2);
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
