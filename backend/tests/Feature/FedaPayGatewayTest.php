<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Jobs\PollMomoStatus;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\MobileMoney\FakeMomoGateway;
use App\Services\MobileMoney\FedaPayGateway;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayException;
use App\Services\MobileMoney\MomoTransactionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FedaPayGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_fedapay_sandbox_flow_creates_transaction_triggers_push_and_checks_status(): void
    {
        Queue::fake([PollMomoStatus::class]);

        config()->set('momo.driver', 'fedapay');
        config()->set('momo.environment', 'sandbox');
        config()->set('momo.base_url', 'https://sandbox-api.fedapay.com/v1');
        config()->set('momo.secret_key', 'sk_sandbox_test_123');
        config()->set('momo.default_mode', 'mtn_open');
        config()->set('momo.country', 'bj');
        config()->set('momo.webhook_secret', 'wh_dev_secret');
        config()->set('momo.currency', 'XOF');

        Http::fake([
            'https://sandbox-api.fedapay.com/v1/transactions' => Http::response([
                'v1/transaction' => [
                    'id' => 456789,
                    'status' => 'pending',
                    'amount' => 30000,
                ],
            ], 201),
            'https://sandbox-api.fedapay.com/v1/transactions/456789/token' => Http::response([
                'token' => 'fp_tok_abc123',
                'url' => 'https://sandbox-process.fedapay.com/fp_tok_abc123',
            ], 200),
            'https://sandbox-api.fedapay.com/v1/transactions/mtn_open' => Http::response([
                'status' => 'pending',
            ], 200),
            'https://sandbox-api.fedapay.com/v1/transactions/456789' => Http::response([
                'v1/transaction' => [
                    'id' => 456789,
                    'status' => 'approved',
                    'amount' => 30000,
                    'currency' => ['iso' => 'XOF'],
                    'custom_metadata' => ['payment_uuid' => 'uuid-ref-1'],
                ],
            ], 200),
        ]);

        $gateway = app(MobileMoneyGateway::class);
        $this->assertInstanceOf(FedaPayGateway::class, $gateway);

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
            ->assertJsonPath('status', PaymentStatus::Pending->value)
            ->assertJsonPath('provider_ref', '456789');

        $status = $gateway->getTransactionStatus('456789');
        $this->assertSame(MomoTransactionStatus::SUCCESSFUL, $status->status);
        $this->assertSame('456789', $status->providerRef);

        $payload = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 456789]]);
        $ts = (string) time();
        $sig = hash_hmac('sha256', "{$ts}.{$payload}", 'wh_dev_secret');
        $header = "t={$ts},v1={$sig}";

        $this->assertTrue($gateway->verifyWebhookSignature((string) $payload, $header));
        $this->assertFalse($gateway->verifyWebhookSignature((string) $payload, "t={$ts},v1=wrong"));
    }

    public function test_missing_fedapay_key_falls_back_to_fake_gateway_in_testing(): void
    {
        config()->set('momo.driver', 'fedapay');
        config()->set('momo.secret_key', '');

        $gateway = app(MobileMoneyGateway::class);

        $this->assertInstanceOf(FakeMomoGateway::class, $gateway);
    }

    public function test_missing_fedapay_key_throws_in_production(): void
    {
        config()->set('momo.driver', 'fedapay');
        config()->set('momo.secret_key', '');

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(MomoGatewayException::class);
            $this->app->make(MobileMoneyGateway::class);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }
}
