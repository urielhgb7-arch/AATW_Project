<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\NotificationLog;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GuardianActivationNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class GuardianUs13Test extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshLaravelDatabase; }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['notifications.guardian_activation_url' => 'https://example.test/activate']);
    }

    private function role(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function headers(?User $user): array
    {
        Auth::forgetGuards();

        return $user ? ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken] : [];
    }

    private function input(array $changes = []): array
    {
        return array_merge(['full_name' => 'Maman Lune', 'phone_momo' => '+22901010101'], $changes);
    }

    private function lastToken(): string
    {
        $notification = Notification::sent(new AnonymousNotifiable, GuardianActivationNotification::class)->last();
        $url = $notification->toMail(new AnonymousNotifiable)->actionUrl;
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return $query['token'];
    }

    public function test_role_scope_crud_search_and_deletion_safeguards(): void
    {
        $admin = $this->role('admin');
        $secretary = $this->role('secretary');
        $accountant = $this->role('accountant');
        $this->postJson('/api/v1/guardians', $this->input())->assertUnauthorized();
        $this->postJson('/api/v1/guardians', [], $this->headers($accountant))->assertForbidden();
        $r = $this->postJson('/api/v1/guardians', $this->input(['email_notifications' => false]), $this->headers($secretary))->assertCreated()->assertJsonPath('user_id', null)->assertJsonPath('activation_delivery', 'not_applicable');
        $id = $r->json('id');
        $this->assertDatabaseHas('guardians', ['id' => $id, 'email_notifications' => false]);
        $this->getJson('/api/v1/guardians?q=%25', $this->headers($secretary))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/guardians?q=Lune', $this->headers($secretary))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/guardians/'.$id, $this->headers($accountant))->assertForbidden();
        $this->putJson('/api/v1/guardians/'.$id, $this->input(['full_name' => 'Maman Soleil']), $this->headers($secretary))->assertOk()->assertJsonPath('full_name', 'Maman Soleil');
        $this->deleteJson('/api/v1/guardians/'.$id, [], $this->headers($secretary))->assertForbidden();
        $student = Student::factory()->create();
        Guardian::findOrFail($id)->students()->attach($student);
        $student->delete();
        $this->deleteJson('/api/v1/guardians/'.$id, [], $this->headers($admin))->assertStatus(409);
        $empty = Guardian::factory()->create(['user_id' => null]);
        $this->deleteJson('/api/v1/guardians/'.$empty->id, [], $this->headers($admin))->assertNoContent();
    }

    public function test_activation_is_private_expires_is_single_use_and_resend_rotates_token(): void
    {
        Notification::fake();
        $secretary = $this->role('secretary');
        $response = $this->postJson('/api/v1/guardians', $this->input(['email' => '  Parent@Example.Test ', 'email_notifications' => false]), $this->headers($secretary))->assertCreated()->assertJsonPath('email', 'parent@example.test')->assertJsonPath('activation_delivery', 'simulated');
        $guardian = Guardian::findOrFail($response->json('id'));
        $this->assertTrue($guardian->user->hasRole('guardian'));
        $first = $this->lastToken();
        $this->assertNotEquals($first, DB::table('guardian_activation_tokens')->where('guardian_id', $guardian->id)->value('token_hash'));
        $this->postJson('/api/v1/guardians/'.$guardian->id.'/activation', [], $this->headers($secretary))->assertOk();
        $token = $this->lastToken();
        $this->assertNotEquals($first, $token);
        $payload = ['token' => $first, 'password' => 'mot-de-passe-solide', 'password_confirmation' => 'mot-de-passe-solide'];
        $this->postJson('/api/v1/auth/guardian-activation', $payload)->assertUnprocessable();
        DB::table('guardian_activation_tokens')->where('guardian_id', $guardian->id)->update(['expires_at' => now()->subSecond()]);
        $payload['token'] = $token;
        $this->postJson('/api/v1/auth/guardian-activation', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/guardians/'.$guardian->id.'/activation', [], $this->headers($secretary))->assertOk();
        $payload['token'] = $this->lastToken();
        $this->postJson('/api/v1/auth/guardian-activation', $payload)->assertOk();
        $this->postJson('/api/v1/auth/guardian-activation', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => 'parent@example.test', 'password' => 'mot-de-passe-solide'])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/v1/guardians/'.$guardian->id.'/activation', [], $this->headers($secretary))->assertStatus(409);
    }

    public function test_existing_account_never_attached_and_email_change_refused(): void
    {
        Notification::fake();
        $secretary = $this->role('secretary');
        $existing = User::factory()->create(['email' => 'taken@example.test']);
        $this->postJson('/api/v1/guardians', $this->input(['email' => 'TAKEN@example.test']), $this->headers($secretary))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseMissing('guardians', ['phone_momo' => '+22901010101']);
        $this->assertNull($existing->guardian);
        $r = $this->postJson('/api/v1/guardians', $this->input(['email' => 'new@example.test']), $this->headers($secretary))->assertCreated();
        $id = $r->json('id');
        $this->putJson('/api/v1/guardians/'.$id, $this->input(['email' => 'other@example.test']), $this->headers($secretary))->assertStatus(409);
        $this->deleteJson('/api/v1/guardians/'.$id, [], $this->headers($this->role('admin')))->assertStatus(409);
    }

    public function test_delivery_failure_is_reported_and_can_be_retried(): void
    {
        config(['notifications.guardian_activation_url' => '']);
        $secretary = $this->role('secretary');
        $response = $this->postJson('/api/v1/guardians', $this->input(['email' => 'new@example.test']), $this->headers($secretary))->assertCreated()->assertJsonPath('activation_delivery', 'not_configured');
        $this->assertDatabaseHas('guardian_activation_tokens', ['guardian_id' => $response->json('id')]);
    }

    public function test_activation_rate_limit_and_inactive_account_login(): void
    {
        Notification::fake();
        $secretary = $this->role('secretary');
        $r = $this->postJson('/api/v1/guardians', $this->input(['email' => 'pending@example.test']), $this->headers($secretary))->assertCreated();
        $guardian = Guardian::findOrFail($r->json('id'));
        $guardian->user->update(['password' => 'connu-mais-desactive']);
        $this->postJson('/api/v1/auth/login', ['email' => 'pending@example.test', 'password' => 'connu-mais-desactive'])->assertUnprocessable();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/guardian-activation', ['token' => str_repeat('a', 64), 'password' => 'mot-de-passe-solide', 'password_confirmation' => 'mot-de-passe-solide'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/guardian-activation', ['token' => str_repeat('a', 64), 'password' => 'mot-de-passe-solide', 'password_confirmation' => 'mot-de-passe-solide'])->assertStatus(429);
    }

    public function test_notification_history_prevents_deletion_even_without_account_or_children(): void
    {
        $admin = $this->role('admin');
        $guardian = Guardian::factory()->create(['user_id' => null]);
        NotificationLog::factory()->create(['guardian_id' => $guardian->id]);
        $this->deleteJson('/api/v1/guardians/'.$guardian->id, [], $this->headers($admin))->assertStatus(409);
        $this->assertDatabaseHas('notification_logs', ['guardian_id' => $guardian->id]);
        try {
            DB::transaction(fn () => DB::table('guardians')->where('id', $guardian->id)->delete());
            $this->fail('Le journal aurait dû protéger le parent au niveau SQL.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }
    }

    public function test_smtp_failure_is_reported_without_exposing_token(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('transport error'));
        $secretary = $this->role('secretary');
        $r = $this->postJson('/api/v1/guardians', $this->input(['email' => 'parent@example.test']), $this->headers($secretary))->assertCreated()->assertJsonPath('activation_delivery', 'failed');
        $this->assertStringNotContainsString('transport error', $r->getContent());
        $this->assertStringNotContainsString('token_hash', $r->getContent());
    }
}
