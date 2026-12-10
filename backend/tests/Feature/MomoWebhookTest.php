<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Events\PaymentSucceeded;
use App\Models\Payment;
use App\Models\StudentFee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesPendingMomoPayment;
use Tests\TestCase;

/**
 * Tests de la story US-18 : webhook Mobile Money.
 *
 * On vérifie la signature HMAC (dont le refus d'un secret vide), la
 * revérification du statut auprès de la passerelle et l'idempotence : un
 * double webhook ne produit qu'un seul crédit et un seul événement.
 */
class MomoWebhookTest extends TestCase
{
    use CreatesPendingMomoPayment;
    use RefreshDatabase;

    private const SECRET = 'secret-webhook-de-test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['momo.webhook_secret' => self::SECRET]);
    }

    public function test_a_valid_signature_confirms_a_successful_payment(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();

        $response = $this->sendWebhook($this->payload($payment), $this->signature($this->payload($payment)));

        $response->assertOk()->assertJson([
            'status' => 'received',
            'payment_status' => 'succeeded',
        ]);

        $payment->refresh();

        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('FAKE-FIN-'.$payment->uuid, $payment->provider_ref);

        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
        Event::assertNotDispatched(PaymentFailed::class);
    }

    public function test_an_invalid_signature_is_rejected(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();
        $payload = $this->payload($payment);

        $this->sendWebhook($payload, hash_hmac('sha256', $payload, 'mauvais-secret'))
            ->assertUnauthorized();

        $payment->refresh();

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->paid_at);
        Event::assertNothingDispatched();
    }

    public function test_an_empty_secret_rejects_every_webhook(): void
    {
        config(['momo.webhook_secret' => '']);

        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();
        $payload = $this->payload($payment);

        $this->sendWebhook($payload, hash_hmac('sha256', $payload, ''))
            ->assertUnauthorized();

        $payment->refresh();

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        Event::assertNothingDispatched();
    }

    public function test_a_duplicate_webhook_does_not_confirm_the_payment_twice(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();
        $payload = $this->payload($payment);
        $signature = $this->signature($payload);

        $this->sendWebhook($payload, $signature)->assertOk();

        $payment->refresh();
        $firstPaidAt = $payment->paid_at;

        $this->sendWebhook($payload, $signature)
            ->assertOk()
            ->assertJson(['payment_status' => 'succeeded']);

        $payment->refresh();

        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertTrue($firstPaidAt->equalTo($payment->paid_at));
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
    }

    public function test_a_failed_status_marks_the_payment_as_failed(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();
        $this->simulateOperatorPhone($payment, '+22997000099');

        $payload = $this->payload($payment);

        $this->sendWebhook($payload, $this->signature($payload))
            ->assertOk()
            ->assertJson(['payment_status' => 'failed']);

        $payment->refresh();

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertNull($payment->paid_at);

        Event::assertDispatchedTimes(PaymentFailed::class, 1);
        Event::assertNotDispatched(PaymentSucceeded::class);
    }

    public function test_a_pending_status_leaves_the_payment_pending(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();
        $this->simulateOperatorPhone($payment, '+22997000000');

        $payload = $this->payload($payment);

        $this->sendWebhook($payload, $this->signature($payload))
            ->assertOk()
            ->assertJson(['payment_status' => 'pending']);

        $payment->refresh();

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        Event::assertNothingDispatched();
    }

    public function test_a_verified_success_is_allocated_to_the_enrollment_fees(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();
        $payload = $this->payload($payment);

        $this->sendWebhook($payload, $this->signature($payload))
            ->assertOk()
            ->assertJson(['payment_status' => 'succeeded']);

        $this->assertDatabaseHas('payment_allocations', [
            'payment_id' => $payment->id,
            'amount' => $payment->amount,
        ]);

        $this->assertSame(
            $payment->amount,
            (int) StudentFee::query()->where('enrollment_id', $payment->enrollment_id)->value('amount_paid'),
        );
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
    }

    public function test_a_success_with_a_wrong_amount_opens_a_reconciliation(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();
        $this->simulateOperatorPhone($payment, '+22997000011', $payment->amount + 1);

        $payload = $this->payload($payment);

        $this->sendWebhook($payload, $this->signature($payload))
            ->assertOk()
            ->assertJson(['payment_status' => 'pending']);

        $payment->refresh();

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertDatabaseHas('payment_reconciliation_cases', [
            'payment_id' => $payment->id,
            'reason' => 'operator_amount_mismatch',
        ]);
        $this->assertDatabaseMissing('payment_allocations', ['payment_id' => $payment->id]);
        Event::assertNotDispatched(PaymentSucceeded::class);
    }

    public function test_an_unknown_payment_is_rejected(): void
    {
        $payload = json_encode([
            'external_id' => '00000000-0000-4000-8000-000000000000',
            'status' => 'SUCCESSFUL',
        ]);

        $this->sendWebhook($payload, $this->signature($payload))
            ->assertNotFound();
    }

    public function test_a_malformed_payload_is_rejected(): void
    {
        $payload = json_encode(['status' => 'SUCCESSFUL']);

        $this->sendWebhook($payload, $this->signature($payload))
            ->assertStatus(422);
    }

    private function pendingPayment(): Payment
    {
        $payment = $this->pendingMomoPayment();

        // Statut déterministe : le numéro simulé ne finit ni par 99 ni par 00.
        $this->simulateOperatorPhone($payment, '+22997000011');

        return $payment;
    }

    private function payload(Payment $payment): string
    {
        return json_encode([
            'external_id' => $payment->uuid,
            'financial_transaction_id' => 'FAKE-FIN-'.$payment->uuid,
            'status' => 'SUCCESSFUL',
            'amount' => (string) $payment->amount,
            'currency' => 'XOF',
            'reason' => null,
        ], JSON_THROW_ON_ERROR);
    }

    private function signature(string $payload): string
    {
        return hash_hmac('sha256', $payload, self::SECRET);
    }

    private function sendWebhook(string $payload, string $signature): TestResponse
    {
        return $this->call(
            'POST',
            '/api/v1/webhooks/momo',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_MOMO_SIGNATURE' => $signature,
            ],
            $payload,
        );
    }

    /**
     * Prépare la réponse simulée de l'opérateur pour le prochain polling.
     */
    private function simulateOperatorPhone(Payment $payment, string $phone, ?int $amount = null): void
    {
        Cache::put('momo.fake.'.$payment->uuid, [
            'phone' => $phone,
            'amount' => $amount ?? $payment->amount,
            'currency' => 'XOF',
        ], now()->addHour());
    }
}
