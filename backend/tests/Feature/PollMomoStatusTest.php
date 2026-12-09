<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Events\PaymentSucceeded;
use App\Jobs\PollMomoStatus;
use App\Models\Payment;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoConfirmationService;
use App\Services\MobileMoney\MomoGatewayException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CreatesPendingMomoPayment;
use Tests\TestCase;

/**
 * Tests de la story US-18 : job de polling Mobile Money.
 *
 * Le job revérifie le statut d'un paiement `pending` à 1, 5 et 15 minutes.
 * Il s'arrête dès que le paiement est tranché et ne dépasse jamais le
 * dernier jalon.
 */
class PollMomoStatusTest extends TestCase
{
    use CreatesPendingMomoPayment;
    use RefreshDatabase;

    public function test_the_job_confirms_a_successful_payment(): void
    {
        Event::fake([PaymentSucceeded::class, PaymentFailed::class]);

        $payment = $this->pendingPayment();

        $this->runJob(new PollMomoStatus($payment->uuid));

        $payment->refresh();

        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertNotNull($payment->paid_at);
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
    }

    public function test_the_job_reschedules_the_next_milestone_while_pending(): void
    {
        Queue::fake();

        $payment = $this->pendingPayment();
        $this->simulateOperatorPhone($payment, '+22997000000');

        $this->runJob(new PollMomoStatus($payment->uuid, 0));

        $payment->refresh();

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        Queue::assertPushed(
            PollMomoStatus::class,
            fn (PollMomoStatus $job): bool => $job->paymentUuid === $payment->uuid && $job->milestone === 1,
        );
    }

    public function test_the_job_stops_after_the_last_milestone(): void
    {
        Queue::fake();

        $payment = $this->pendingPayment();
        $this->simulateOperatorPhone($payment, '+22997000000');

        $this->runJob(new PollMomoStatus($payment->uuid, 2));

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_the_job_stops_when_a_reconciliation_is_open(): void
    {
        Queue::fake();

        $payment = $this->pendingPayment();
        $this->simulateOperatorPhone($payment, '+22997000011', $payment->amount + 1);

        $this->runJob(new PollMomoStatus($payment->uuid, 0));

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id]);
        Queue::assertNothingPushed();
    }

    public function test_the_job_ignores_a_payment_that_is_already_final(): void
    {
        $payment = Payment::factory()->create([
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);

        $this->mock(MobileMoneyGateway::class, function ($mock): void {
            $mock->shouldNotReceive('getTransactionStatus');
        });

        $this->runJob(new PollMomoStatus($payment->uuid));

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }

    public function test_a_transient_gateway_failure_waits_for_the_next_milestone(): void
    {
        Queue::fake();

        $payment = $this->pendingPayment();

        $this->mock(MobileMoneyGateway::class, function ($mock): void {
            $mock->shouldReceive('getTransactionStatus')
                ->once()
                ->andThrow(new MomoGatewayException('Timeout opérateur', isTransient: true));
        });

        $this->runJob(new PollMomoStatus($payment->uuid, 0));

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        Queue::assertPushed(
            PollMomoStatus::class,
            fn (PollMomoStatus $job): bool => $job->milestone === 1,
        );
    }

    public function test_schedule_for_queues_the_first_poll(): void
    {
        Queue::fake();

        $payment = $this->pendingPayment();

        PollMomoStatus::scheduleFor($payment);

        Queue::assertPushed(
            PollMomoStatus::class,
            fn (PollMomoStatus $job): bool => $job->paymentUuid === $payment->uuid && $job->milestone === 0,
        );
    }

    private function pendingPayment(): Payment
    {
        $payment = $this->pendingMomoPayment();

        // Statut déterministe : le numéro simulé ne finit ni par 99 ni par 00.
        $this->simulateOperatorPhone($payment, '+22997000011');

        return $payment;
    }

    private function runJob(PollMomoStatus $job): void
    {
        $job->handle(
            app(MobileMoneyGateway::class),
            app(MomoConfirmationService::class),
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
