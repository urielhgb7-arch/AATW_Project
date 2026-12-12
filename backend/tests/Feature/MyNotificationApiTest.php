<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentSucceededNotification;
use App\Services\Notifications\PaymentNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** US-42 : la cloche relit les notifications in-app enregistrées par US-29. */
class MyNotificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['admin', 'accountant', 'secretary', 'guardian'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function headers(User $user): array
    {
        Auth::forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('us42')->plainTextToken];
    }

    private function notify(User $user, array $data, ?string $readAt = null): string
    {
        $id = (string) Str::uuid();
        $user->notifications()->create(['id' => $id, 'type' => PaymentSucceededNotification::class, 'data' => $data, 'read_at' => $readAt]);

        return $id;
    }

    public function test_payment_notification_sent_by_us29_appears_in_the_bell_and_can_be_marked_read(): void
    {
        $parent = $this->user('guardian');
        $enrollment = Enrollment::factory()->create();
        Guardian::factory()->create(['user_id' => $parent->id, 'email_notifications' => false])->students()->attach($enrollment->student_id);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => 25000]);

        app(PaymentNotifier::class)->paymentSucceeded($payment);

        $response = $this->getJson('/api/v1/notifications', $this->headers($parent))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.title', 'Paiement confirmé')
            ->assertJsonPath('data.0.link', '/payments/'.$payment->uuid)
            ->assertJsonPath('data.0.read_at', null);
        $this->assertStringContainsString('25', $response->json('data.0.body'));
        $this->assertSame(1, DB::table('notification_logs')->where('channel', 'in_app')->count());

        $id = $response->json('data.0.id');
        $this->patchJson("/api/v1/notifications/{$id}/read", [], $this->headers($parent))->assertNoContent();
        $this->patchJson("/api/v1/notifications/{$id}/read", [], $this->headers($parent))->assertNoContent();
        $this->getJson('/api/v1/notifications', $this->headers($parent))->assertOk()
            ->assertJsonPath('unread_count', 0)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/notifications?unread=true', $this->headers($parent))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unread_filter_ordering_and_isolation_between_users(): void
    {
        $me = $this->user('secretary');
        $other = $this->user('accountant');
        $this->notify($me, ['type' => 'refund_processed', 'amount' => 1000, 'student' => 'Koffi'], now()->toDateTimeString());
        $this->notify($me, ['type' => 'payment_failed', 'amount' => 500, 'student' => 'Koffi']);
        $foreign = $this->notify($other, ['type' => 'payment_failed', 'amount' => 1]);

        $this->getJson('/api/v1/notifications', $this->headers($me))->assertOk()
            ->assertJsonPath('unread_count', 1)->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/notifications?unread=true', $this->headers($me))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Paiement échoué')->assertJsonPath('data.0.link', null);
        $this->getJson('/api/v1/notifications?unread=maybe', $this->headers($me))->assertUnprocessable();

        $this->patchJson("/api/v1/notifications/{$foreign}/read", [], $this->headers($me))->assertNotFound();
        $this->assertNull($other->notifications()->first()->read_at);
        $this->patchJson('/api/v1/notifications/'.Str::uuid().'/read', [], $this->headers($me))->assertNotFound();
    }

    public function test_requires_authentication_and_a_known_role(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->getJson('/api/v1/notifications', $this->headers(User::factory()->create()))->assertForbidden();
    }
}
