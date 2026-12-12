<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Events\PaymentReconciliationRequired;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Services\Payments\PaymentAllocationIntent;
use App\Services\Payments\VerifiedMomoPayment;
use App\Services\Payments\VerifiedPaymentEvidence;
use App\Services\Payments\VerifiedPaymentResult;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

/** Uses committed fixtures and a second PostgreSQL connection, not RefreshDatabase. */
class PaymentReconciliationCommitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DisposablePostgres::verify();
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
        config(['database.connections.us23_observer' => DB::connection()->getConfig()]);
        DB::purge('us23_observer');
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack(0);
        }
        DB::disconnect('us23_observer');
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_alert_runs_only_after_real_commit_and_another_connection_can_see_the_case(): void
    {
        [$payment, $fee] = $this->fixture();
        $seen = [];
        Event::listen(PaymentReconciliationRequired::class, function (PaymentReconciliationRequired $event) use (&$seen): void {
            $observer = DB::connection('us23_observer');
            $seen[] = [
                'case' => $observer->table('payment_reconciliation_cases')->where('id', $event->caseId)->exists(),
                'observations' => $observer->table('payment_reconciliation_observations')->where('case_id', $event->caseId)->count(),
                'transaction_level' => DB::transactionLevel(),
                'reason' => $event->reason,
            ];
        });

        DB::beginTransaction();
        $result = $this->reconcile($payment);
        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
        $this->assertSame([], $seen);
        $this->assertSame(1, DB::table('payment_reconciliation_cases')->count());
        $this->assertSame(0, DB::connection('us23_observer')->table('payment_reconciliation_cases')->count());
        DB::commit();

        $this->assertSame([[
            'case' => true,
            'observations' => 1,
            'transaction_level' => 0,
            'reason' => 'operator_amount_mismatch',
        ]], $seen);
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(0, $payment->allocations()->count());
    }

    public function test_outer_rollback_leaves_no_case_or_alert(): void
    {
        [$payment, $fee] = $this->fixture();
        $alerts = 0;
        Event::listen(PaymentReconciliationRequired::class, function () use (&$alerts): void {
            $alerts++;
        });

        DB::beginTransaction();
        $this->reconcile($payment);
        $this->assertSame(1, DB::table('payment_reconciliation_cases')->count());
        $this->assertSame(0, $alerts);
        DB::rollBack();

        $this->assertSame(0, $alerts);
        $this->assertSame(0, DB::connection('us23_observer')->table('payment_reconciliation_cases')->count());
        $this->assertSame(0, DB::table('payment_reconciliation_observations')->count());
        $this->assertSame(0, $fee->fresh()->amount_paid);
    }

    public function test_listener_failure_does_not_reverse_the_committed_case(): void
    {
        [$payment] = $this->fixture();
        Event::listen(PaymentReconciliationRequired::class, function (): void {
            throw new \RuntimeException('alert unavailable');
        });

        $result = $this->reconcile($payment);

        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
        $this->assertTrue(DB::connection('us23_observer')->table('payment_reconciliation_cases')
            ->where('id', $result->reconciliationCaseId)->exists());
        $this->assertSame(1, DB::connection('us23_observer')->table('payment_reconciliation_observations')
            ->where('case_id', $result->reconciliationCaseId)->count());
    }

    /** @return array{Payment, StudentFee} */
    private function fixture(): array
    {
        $enrollment = Enrollment::factory()->create();
        $fee = StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'amount_due' => 100,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);
        $payment = DB::transaction(function () use ($enrollment): Payment {
            Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::factory()->create([
                'enrollment_id' => $enrollment->id,
                'method' => 'momo',
                'amount' => 50,
                'status' => PaymentStatus::Initiated,
                'paid_at' => null,
            ]);
            app(PaymentAllocationIntent::class)->record($payment, null);
            $payment->update(['status' => PaymentStatus::Pending]);

            return $payment;
        });

        return [$payment, $fee];
    }

    private function reconcile(Payment $payment): VerifiedPaymentResult
    {
        return app(VerifiedMomoPayment::class)->confirm(
            $payment,
            new VerifiedPaymentEvidence($payment->uuid, 'FIN-'.$payment->uuid, 49, 'XOF'),
        );
    }
}
