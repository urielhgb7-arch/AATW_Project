<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\MobileMoney\FakeMomoGateway;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayException;
use App\Services\MobileMoney\MomoTransactionStatus;
use App\Services\MobileMoney\MtnMomoSandboxGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MtnMomoSandboxGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_sandbox_end_to_end_request_to_pay_and_status_polling(): void
    {
        Cache::flush();

        config()->set('momo.driver', 'mtn_sandbox');
        config()->set('momo.environment', 'sandbox');
        config()->set('momo.base_url', 'https://sandbox.momodeveloper.mtn.com');
        config()->set('momo.api_user', 'sandbox-user');
        config()->set('momo.api_key', 'sandbox-key');
        config()->set('momo.subscription_key', 'sub-key-123');
        config()->set('momo.webhook_secret', 'wh-secret');
        config()->set('momo.currency', 'XOF');

        Http::fake([
            'https://sandbox.momodeveloper.mtn.com/collection/token/' => Http::response([
                'access_token' => 'jwt-sandbox-token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ], 200),
            'https://sandbox.momodeveloper.mtn.com/collection/v1_0/requesttopay' => Http::response('', 202),
            'https://sandbox.momodeveloper.mtn.com/collection/v1_0/requesttopay/*' => Http::response([
                'amount' => '30000',
                'currency' => 'XOF',
                'financialTransactionId' => '987654321',
                'externalId' => 'uuid-test',
                'status' => 'SUCCESSFUL',
            ], 200),
        ]);

        $gateway = app(MobileMoneyGateway::class);
        $this->assertInstanceOf(MtnMomoSandboxGateway::class, $gateway);

        Role::firstOrCreate(['name' => 'guardian', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('guardian');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        $student = Student::factory()->create();
        GuardianStudent::factory()->payer()->create([
            'guardian_id' => $guardian->id,
            'student_id' => $student->id,
        ]);
        $enrollment = Enrollment::factory()->create(['student_id' => $student->id]);
        StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'amount_due' => 30000,
            'amount_paid' => 0,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 30000,
            'payer_phone' => '22997000001',
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', PaymentStatus::Pending->value);

        $uuid = $response->json('uuid');
        $status = $gateway->getTransactionStatus($uuid);

        $this->assertSame(MomoTransactionStatus::SUCCESSFUL, $status->status);
        $this->assertSame('987654321', $status->providerRef);

        $payload = json_encode(['external_id' => $uuid, 'status' => 'SUCCESSFUL']);
        $signature = hash_hmac('sha256', (string) $payload, 'wh-secret');
        $this->assertTrue($gateway->verifyWebhookSignature((string) $payload, $signature));
        $this->assertFalse($gateway->verifyWebhookSignature((string) $payload, 'invalid-signature'));
    }

    public function test_missing_sandbox_keys_falls_back_to_fake_gateway_in_testing(): void
    {
        config()->set('momo.driver', 'mtn_sandbox');
        config()->set('momo.base_url', 'https://sandbox.momodeveloper.mtn.com');
        config()->set('momo.api_user', '');
        config()->set('momo.api_key', '');
        config()->set('momo.subscription_key', '');

        $gateway = app(MobileMoneyGateway::class);

        $this->assertInstanceOf(FakeMomoGateway::class, $gateway);
    }

    public function test_missing_sandbox_keys_throws_in_production(): void
    {
        config()->set('momo.driver', 'mtn_sandbox');
        config()->set('momo.base_url', 'https://sandbox.momodeveloper.mtn.com');
        config()->set('momo.api_user', '');
        config()->set('momo.api_key', '');
        config()->set('momo.subscription_key', '');

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(MomoGatewayException::class);
            $this->app->make(MobileMoneyGateway::class);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_production_driver_is_rejected_until_implemented(): void
    {
        config()->set('momo.driver', 'production');

        $this->expectException(MomoGatewayException::class);
        $this->app->make(MobileMoneyGateway::class);
    }
}
