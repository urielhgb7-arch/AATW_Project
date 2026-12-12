<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Jobs\PollMomoStatus;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\MobileMoney\FakeMomoGateway;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayException;
use App\Services\MobileMoney\MomoTransactionStatus;
use App\Services\MobileMoney\MtnMomoSandboxGateway;
use App\Services\Payments\VerifiedMomoPayment;
use App\Services\Payments\VerifiedPaymentEvidence;
use App\Services\Payments\VerifiedPaymentResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MtnMomoSandboxGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_sandbox_end_to_end_request_to_pay_and_status_polling(): void
    {
        Cache::flush();
        Queue::fake([PollMomoStatus::class]);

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

    public function test_uncertain_operator_responses_are_transient_and_unknown_status_stays_pending(): void
    {
        Cache::flush();

        config()->set('momo.driver', 'mtn_sandbox');
        config()->set('momo.environment', 'sandbox');
        config()->set('momo.base_url', 'https://sandbox.momodeveloper.mtn.com');
        config()->set('momo.api_user', 'sandbox-user');
        config()->set('momo.api_key', 'sandbox-key');
        config()->set('momo.subscription_key', 'sub-key-123');

        Http::fake([
            'https://sandbox.momodeveloper.mtn.com/collection/token/' => Http::response([
                'access_token' => 'jwt-sandbox-token',
                'expires_in' => 3600,
            ], 200),
            'https://sandbox.momodeveloper.mtn.com/collection/v1_0/requesttopay' => Http::sequence()
                ->push('Gateway Timeout', 504)
                ->push('Rate Limited', 429)
                ->push('Invalid Payload', 400),
            'https://sandbox.momodeveloper.mtn.com/collection/v1_0/requesttopay/*' => Http::sequence()
                ->push('Service Unavailable', 503)
                ->push(['status' => 'PROCESSING_UNKNOWN'], 200),
        ]);

        $gateway = app(MtnMomoSandboxGateway::class);

        try {
            $gateway->requestToPay('uuid-504', 10000, '22997000001');
            $this->fail('Expected MomoGatewayException on 504');
        } catch (MomoGatewayException $exception) {
            $this->assertTrue($exception->isTransient);
        }

        try {
            $gateway->requestToPay('uuid-429', 10000, '22997000001');
            $this->fail('Expected MomoGatewayException on 429');
        } catch (MomoGatewayException $exception) {
            $this->assertTrue($exception->isTransient);
        }

        try {
            $gateway->requestToPay('uuid-400', 10000, '22997000001');
            $this->fail('Expected MomoGatewayException on 400');
        } catch (MomoGatewayException $exception) {
            $this->assertFalse($exception->isTransient);
        }

        try {
            $gateway->getTransactionStatus('uuid-503');
            $this->fail('Expected MomoGatewayException on status 503');
        } catch (MomoGatewayException $exception) {
            $this->assertTrue($exception->isTransient);
        }

        $unknown = $gateway->getTransactionStatus('uuid-unknown');
        $this->assertSame(MomoTransactionStatus::PENDING, $unknown->status);
    }

    public function test_uuid_status_lookup_supports_us23_verified_momo_confirmation(): void
    {
        Cache::flush();
        Queue::fake([PollMomoStatus::class]);

        config()->set('momo.driver', 'mtn_sandbox');
        config()->set('momo.environment', 'sandbox');
        config()->set('momo.base_url', 'https://sandbox.momodeveloper.mtn.com');
        config()->set('momo.api_user', 'sandbox-user');
        config()->set('momo.api_key', 'sandbox-key');
        config()->set('momo.subscription_key', 'sub-key-123');
        config()->set('momo.currency', 'XOF');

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
            'amount_due' => 25000,
            'amount_paid' => 0,
        ]);

        Http::fake([
            'https://sandbox.momodeveloper.mtn.com/collection/token/' => Http::response([
                'access_token' => 'jwt-sandbox-token',
                'expires_in' => 3600,
            ], 200),
            'https://sandbox.momodeveloper.mtn.com/collection/v1_0/requesttopay' => Http::response('', 202),
            'https://sandbox.momodeveloper.mtn.com/collection/v1_0/requesttopay/*' => Http::response([
                'amount' => '25000',
                'currency' => 'XOF',
                'financialTransactionId' => 'mtn-fin-tx-777',
                'status' => 'SUCCESSFUL',
            ], 200),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 25000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202);

        $uuid = (string) $response->json('uuid');
        $payment = Payment::query()->where('uuid', $uuid)->firstOrFail();

        $status = app(MobileMoneyGateway::class)->getTransactionStatus($uuid);
        $this->assertSame($uuid, $status->referenceId);
        $this->assertSame(MomoTransactionStatus::SUCCESSFUL, $status->status);

        $evidence = new VerifiedPaymentEvidence(
            referenceId: $status->referenceId,
            providerRef: $status->providerRef,
            amount: $status->amount,
            currency: $status->currency,
        );

        $result = app(VerifiedMomoPayment::class)->confirm($payment, $evidence);
        $this->assertSame(VerifiedPaymentResult::ALLOCATED, $result->outcome);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }
}
