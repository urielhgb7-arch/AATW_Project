<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Jobs\PollMomoStatus;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayException;
use App\Services\MobileMoney\MomoRequestToPayResult;
use App\Services\MobileMoney\MomoTransactionStatus;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MomoPaymentInitiationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guardian_can_initiate_momo_payment_and_amount_is_capped_to_balance(): void
    {
        $this->bindFakeGateway(accepted: true);

        [$parentUser, $enrollment, $fee] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 10000);
        Sanctum::actingAs($parentUser);

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 80000,
            'payer_phone' => '+22997000001',
            'student_fee_id' => $fee->id,
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('amount', 40000)
            ->assertJsonPath('status', PaymentStatus::Pending->value)
            ->assertJsonPath('method', 'momo')
            ->assertJsonPath('target_student_fee_id', $fee->id);

        $this->assertDatabaseHas('payments', [
            'enrollment_id' => $enrollment->id,
            'target_student_fee_id' => $fee->id,
            'amount' => 40000,
            'status' => PaymentStatus::Pending->value,
            'payer_phone' => '22997000001',
        ]);
    }

    public function test_pending_payment_prevents_double_payment_exceeding_remaining_balance(): void
    {
        $this->bindFakeGateway(accepted: true);

        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 50000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 50000,
            'payer_phone' => '22997000001',
        ])->assertStatus(422);
    }

    public function test_cancelled_enrollment_cannot_be_paid_via_momo(): void
    {
        $this->bindFakeGateway(accepted: true);

        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        $enrollment->update(['status' => 'cancelled']);
        Sanctum::actingAs($parentUser);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 25000,
            'payer_phone' => '22997000001',
        ])->assertStatus(422);
    }

    public function test_idempotency_key_generates_distinct_uuid_and_replays_even_after_balance_drops(): void
    {
        $this->bindFakeGateway(accepted: true);

        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 60000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $key = (string) Str::uuid();

        $first = $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 60000,
            'payer_phone' => '22997000001',
        ]);

        // Même après ce paiement qui consomme tout le solde disponible, le retry idempotent doit réussir.
        $second = $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 60000,
            'payer_phone' => '22997000001',
        ]);

        $first->assertStatus(202);
        $second->assertStatus(202)
            ->assertJsonPath('uuid', $first->json('uuid'));

        $this->assertNotSame($key, $first->json('uuid'));
        $this->assertSame(1, Payment::where('idempotency_key', $key)->count());
    }

    public function test_reusing_idempotency_key_for_different_enrollment_or_amount_returns_409(): void
    {
        $this->bindFakeGateway(accepted: true);

        [$parentUser, $firstEnrollment] = $this->createParentWithEnrollment(amountDue: 60000, amountPaid: 0);
        $secondStudent = Student::factory()->create();
        GuardianStudent::factory()->payer()->create([
            'guardian_id' => $parentUser->guardian->id,
            'student_id' => $secondStudent->id,
        ]);
        $secondEnrollment = Enrollment::factory()->create([
            'student_id' => $secondStudent->id,
            'status' => 'confirmed',
        ]);
        StudentFee::factory()->create([
            'enrollment_id' => $secondEnrollment->id,
            'amount_due' => 60000,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);

        Sanctum::actingAs($parentUser);

        $key = (string) Str::uuid();

        $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $firstEnrollment->id,
            'amount' => 25000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202);

        $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $secondEnrollment->id,
            'amount' => 25000,
            'payer_phone' => '22997000001',
        ])->assertStatus(409);

        $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $firstEnrollment->id,
            'amount' => 30000,
            'payer_phone' => '22997000001',
        ])->assertStatus(409);
    }

    public function test_passing_known_payment_uuid_as_idempotency_key_does_not_leak_another_payment(): void
    {
        $this->bindFakeGateway(accepted: true);

        [, $otherEnrollment] = $this->createParentWithEnrollment(amountDue: 40000, amountPaid: 0);
        $otherPayment = Payment::factory()->create([
            'enrollment_id' => $otherEnrollment->id,
            'amount' => 40000,
            'status' => PaymentStatus::Succeeded,
        ]);

        [$parentUser, $ownEnrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $response = $this->withHeader('Idempotency-Key', $otherPayment->uuid)
            ->postJson('/api/v1/payments/momo', [
                'enrollment_id' => $ownEnrollment->id,
                'amount' => 15000,
                'payer_phone' => '22997000002',
            ]);

        $response->assertStatus(202)
            ->assertJsonPath('enrollment_id', $ownEnrollment->id);
        $this->assertNotSame($otherPayment->uuid, $response->json('uuid'));
    }

    public function test_guardian_cannot_pay_for_another_familys_student(): void
    {
        $this->bindFakeGateway(accepted: true);

        [, $enrollment] = $this->createParentWithEnrollment(amountDue: 30000, amountPaid: 0);
        $otherParent = $this->createUserWithRole('guardian');
        Guardian::factory()->create(['user_id' => $otherParent->id]);

        Sanctum::actingAs($otherParent);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 15000,
            'payer_phone' => '22997000099',
        ])->assertStatus(403);
    }

    public function test_explicit_gateway_failure_marks_payment_failed_and_masks_raw_error_in_502(): void
    {
        $this->bindFakeGateway(accepted: false, throws: true, transient: false);

        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 20000,
            'payer_phone' => '22997000001',
        ]);

        $response->assertStatus(502)
            ->assertJson(['message' => 'Le service Mobile Money est momentanément indisponible.']);

        $this->assertDatabaseHas('payments', [
            'enrollment_id' => $enrollment->id,
            'status' => PaymentStatus::Failed->value,
        ]);
    }

    public function test_gateway_timeout_keeps_payment_pending_for_reconciliation(): void
    {
        $this->bindFakeGateway(accepted: false, throws: true, transient: true);

        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 20000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202)
            ->assertJsonPath('status', PaymentStatus::Pending->value);

        $this->assertDatabaseHas('payments', [
            'enrollment_id' => $enrollment->id,
            'status' => PaymentStatus::Pending->value,
        ]);
    }

    public function test_guardian_can_poll_own_payment_status_by_uuid(): void
    {
        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        $payment = Payment::factory()->create([
            'enrollment_id' => $enrollment->id,
            'method' => 'momo',
            'status' => PaymentStatus::Pending,
            'amount' => 25000,
        ]);

        Sanctum::actingAs($parentUser);

        $this->getJson("/api/v1/payments/{$payment->uuid}")
            ->assertOk()
            ->assertJsonPath('uuid', $payment->uuid)
            ->assertJsonPath('status', PaymentStatus::Pending->value);
    }

    public function test_allocation_intent_is_persisted_before_gateway_call_and_survives_target_deletion(): void
    {
        [$parentUser, $enrollment, $fee] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $baselineLevel = DB::connection()->transactionLevel();
        $observedBeforeGateway = [];

        $this->bindCustomGateway(function (string $referenceId) use (&$observedBeforeGateway): MomoRequestToPayResult {
            $stored = Payment::query()->where('uuid', $referenceId)->firstOrFail();
            $observedBeforeGateway = [
                'transaction_level' => DB::connection()->transactionLevel(),
                'status' => $stored->status,
                'intent_recorded' => $stored->allocation_intent_recorded,
                'target_snapshot' => $stored->allocation_target_snapshot,
            ];

            return new MomoRequestToPayResult(true, 'pending', "gw-{$referenceId}");
        });

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 30000,
            'payer_phone' => '22997000001',
            'student_fee_id' => $fee->id,
        ]);

        $response->assertStatus(202);
        $this->assertSame($baselineLevel, $observedBeforeGateway['transaction_level']);
        $this->assertSame(PaymentStatus::Initiated, $observedBeforeGateway['status']);
        $this->assertTrue($observedBeforeGateway['intent_recorded']);
        $this->assertSame($fee->id, $observedBeforeGateway['target_snapshot']);

        $fee->delete();

        $payment = Payment::query()->where('uuid', $response->json('uuid'))->firstOrFail();
        $this->assertNull($payment->target_student_fee_id);
        $this->assertTrue($payment->allocation_intent_recorded);
        $this->assertSame($fee->id, $payment->allocation_target_snapshot);
    }

    public function test_allocation_intent_records_explicit_null_when_no_target_fee_is_given(): void
    {
        $this->bindFakeGateway(accepted: true);

        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 20000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202);

        $payment = Payment::query()->where('uuid', $response->json('uuid'))->firstOrFail();
        $this->assertTrue($payment->allocation_intent_recorded);
        $this->assertNull($payment->allocation_target_snapshot);
    }

    public function test_amount_above_int32_limit_is_rejected_after_capping_but_smaller_balance_caps_safely(): void
    {
        $this->bindFakeGateway(accepted: true);

        [$parentUser, $smallEnrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $smallEnrollment->id,
            'amount' => 2500000000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202)
            ->assertJsonPath('amount', 50000);

        $bigStudent = Student::factory()->create();
        GuardianStudent::factory()->payer()->create([
            'guardian_id' => $parentUser->guardian->id,
            'student_id' => $bigStudent->id,
        ]);
        $bigEnrollment = Enrollment::factory()->create([
            'student_id' => $bigStudent->id,
            'status' => 'confirmed',
        ]);
        StudentFee::factory()->create([
            'enrollment_id' => $bigEnrollment->id,
            'amount_due' => 1500000000,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);
        StudentFee::factory()->create([
            'enrollment_id' => $bigEnrollment->id,
            'amount_due' => 1500000000,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $bigEnrollment->id,
            'amount' => 2500000000,
            'payer_phone' => '22997000001',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_inconsistent_student_fee_balance_is_rejected_before_calling_gateway(): void
    {
        $gatewayCalled = false;
        $this->bindCustomGateway(function () use (&$gatewayCalled): MomoRequestToPayResult {
            $gatewayCalled = true;

            return new MomoRequestToPayResult(true, 'pending', 'unexpected');
        });

        [$parentUser, $enrollment, $fee] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 10000);
        $fee->forceFill(['status' => StudentFeeStatus::Paid])->save();

        Sanctum::actingAs($parentUser);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 10000,
            'payer_phone' => '22997000001',
        ])->assertStatus(422);

        $this->assertFalse($gatewayCalled);
    }

    public function test_late_gateway_response_does_not_overwrite_confirmed_payment(): void
    {
        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $this->bindCustomGateway(function (string $referenceId): MomoRequestToPayResult {
            Payment::query()->where('uuid', $referenceId)->update([
                'status' => PaymentStatus::Succeeded->value,
                'paid_at' => now(),
            ]);

            throw new MomoGatewayException('Réponse tardive refusée', isTransient: false);
        });

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 25000,
            'payer_phone' => '22997000001',
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', PaymentStatus::Succeeded->value);
    }

    public function test_unsafe_provider_ref_keeps_payment_pending_with_null_provider_ref(): void
    {
        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 50000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $this->bindCustomGateway(fn () => new MomoRequestToPayResult(true, 'pending', "bad\0ref"));

        $response = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 15000,
            'payer_phone' => '22997000001',
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', PaymentStatus::Pending->value)
            ->assertJsonPath('provider_ref', null);
    }

    public function test_pending_initiation_and_transient_timeout_schedule_momo_status_polling(): void
    {
        Queue::fake([PollMomoStatus::class]);

        $this->bindFakeGateway(accepted: true);
        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 60000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $key = (string) Str::uuid();
        $first = $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 25000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202);

        $uuid1 = (string) $first->json('uuid');

        // Un retry idempotent ne doit pas replanifier un second polling.
        $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 25000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202);

        Queue::assertPushed(PollMomoStatus::class, 1);
        Queue::assertPushed(
            PollMomoStatus::class,
            fn (PollMomoStatus $job): bool => $job->paymentUuid === $uuid1 && $job->milestone === 0,
        );

        $this->bindFakeGateway(accepted: false, throws: true, transient: true);
        $second = $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 15000,
            'payer_phone' => '22997000001',
        ])->assertStatus(202);

        $uuid2 = (string) $second->json('uuid');
        Queue::assertPushed(PollMomoStatus::class, 2);
        Queue::assertPushed(
            PollMomoStatus::class,
            fn (PollMomoStatus $job): bool => $job->paymentUuid === $uuid2 && $job->milestone === 0,
        );
    }

    public function test_explicit_failure_does_not_schedule_momo_status_polling(): void
    {
        Queue::fake([PollMomoStatus::class]);

        $this->bindFakeGateway(accepted: false, throws: true, transient: false);
        [$parentUser, $enrollment] = $this->createParentWithEnrollment(amountDue: 40000, amountPaid: 0);
        Sanctum::actingAs($parentUser);

        $this->postJson('/api/v1/payments/momo', [
            'enrollment_id' => $enrollment->id,
            'amount' => 20000,
            'payer_phone' => '22997000001',
        ])->assertStatus(502);

        Queue::assertNothingPushed();
    }

    private function createParentWithEnrollment(int $amountDue, int $amountPaid): array
    {
        $user = $this->createUserWithRole('guardian');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        $student = Student::factory()->create();

        GuardianStudent::factory()->payer()->create([
            'guardian_id' => $guardian->id,
            'student_id' => $student->id,
        ]);

        $enrollment = Enrollment::factory()->create([
            'student_id' => $student->id,
            'status' => 'confirmed',
        ]);

        $fee = StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'amount_due' => $amountDue,
            'amount_paid' => $amountPaid,
            'status' => $amountPaid > 0 ? StudentFeeStatus::Partial : StudentFeeStatus::Pending,
        ]);

        return [$user, $enrollment, $fee];
    }

    private function createUserWithRole(string $roleName): User
    {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($roleName);

        return $user;
    }

    private function bindFakeGateway(bool $accepted, bool $throws = false, bool $transient = false): void
    {
        $this->bindCustomGateway(function (string $referenceId) use ($accepted, $throws, $transient): MomoRequestToPayResult {
            if ($throws) {
                throw new MomoGatewayException(
                    message: $transient ? 'Timeout opérateur' : 'DEBUG_UPSTREAM_SECRET_DETAIL',
                    isTransient: $transient,
                );
            }

            return new MomoRequestToPayResult($accepted, 'pending', $referenceId);
        });
    }

    private function bindCustomGateway(Closure $onRequestToPay): void
    {
        $gateway = new class implements MobileMoneyGateway
        {
            public ?Closure $handler = null;

            public function requestToPay(
                string $referenceId,
                int $amount,
                string $payerPhone,
                string $currency = 'XOF',
                string $payerMessage = 'Paiement frais de scolarité',
            ): MomoRequestToPayResult {
                return ($this->handler)($referenceId, $amount, $payerPhone, $currency, $payerMessage);
            }

            public function getTransactionStatus(string $referenceId): MomoTransactionStatus
            {
                return new MomoTransactionStatus($referenceId, MomoTransactionStatus::PENDING);
            }

            public function verifyWebhookSignature(string $rawPayload, string $signature): bool
            {
                return true;
            }
        };

        $gateway->handler = $onRequestToPay;
        $this->app->instance(MobileMoneyGateway::class, $gateway);
    }
}
