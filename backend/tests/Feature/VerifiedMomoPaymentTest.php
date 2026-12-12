<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Events\PaymentReconciliationRequired;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Services\Payments\PaymentAllocationException;
use App\Services\Payments\PaymentAllocationIntent;
use App\Services\Payments\PaymentAllocator;
use App\Services\Payments\VerifiedMomoPayment;
use App\Services\Payments\VerifiedPaymentEvidence;
use App\Services\Payments\VerifiedPaymentResult;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class VerifiedMomoPaymentTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    public function test_verified_success_is_allocated_atomically_and_replay_is_not_credited_again(): void
    {
        Event::fake([PaymentReconciliationRequired::class]);
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 70, null);
        $evidence = $this->evidence($payment);

        $first = app(VerifiedMomoPayment::class)->confirm($payment, $evidence);
        $second = app(VerifiedMomoPayment::class)->confirm($payment->fresh(), $evidence);

        $this->assertSame(VerifiedPaymentResult::ALLOCATED, $first->outcome);
        $this->assertSame(VerifiedPaymentResult::REPLAY, $second->outcome);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertSame(70, $fee->fresh()->amount_paid);
        $this->assertSame(70, $payment->allocations()->sum('amount'));
        $this->assertSame(1, $payment->allocations()->count());
        $this->assertSame(0, DB::table('payment_reconciliation_cases')->count());
        Event::assertNotDispatched(PaymentReconciliationRequired::class);
    }

    public function test_direct_allocator_rejects_momo_without_matching_verified_evidence(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);
        $allocator = app(PaymentAllocator::class);

        try {
            $allocator->allocate($payment);
            $this->fail('Un MoMo ne doit pas être imputé par le point d’entrée générique.');
        } catch (PaymentAllocationException $exception) {
            $this->assertSame('verified_confirmation_required', $exception->reason);
        }
        try {
            $allocator->allocateVerifiedMomo($payment, new VerifiedPaymentEvidence($payment->uuid, 'FIN-'.$payment->uuid, 49, 'XOF'));
            $this->fail('Une preuve incohérente ne doit pas être imputée directement.');
        } catch (PaymentAllocationException $exception) {
            $this->assertSame('operator_amount_mismatch', $exception->reason);
        }
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(0, DB::table('payment_reconciliation_cases')->count());
    }

    public function test_deleted_target_is_not_redistributed_and_verified_success_is_durable(): void
    {
        Event::fake([PaymentReconciliationRequired::class]);
        [$enrollment, $other] = $this->fixture(100);
        $target = StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'amount_due' => 100,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);
        $payment = $this->momo($enrollment, 50, $target->id);
        $targetId = $target->id;
        $target->delete();
        $this->assertSame($targetId, (int) $payment->fresh()->allocation_target_snapshot);

        $first = app(VerifiedMomoPayment::class)->confirm($payment, $this->evidence($payment));
        $second = app(VerifiedMomoPayment::class)->confirm($payment->fresh(), $this->evidence($payment));

        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $first->outcome);
        $this->assertSame($first->reconciliationCaseId, $second->reconciliationCaseId);
        $this->assertSame(0, $other->fresh()->amount_paid);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertDatabaseHas('payment_reconciliation_cases', [
            'id' => $first->reconciliationCaseId,
            'payment_id' => $payment->id,
            'reason' => 'target_unavailable',
            'previous_payment_status' => 'pending',
            'resolved_at' => null,
        ]);
        $this->assertDatabaseHas('payment_reconciliation_observations', [
            'case_id' => $first->reconciliationCaseId,
            'operator_reference' => $payment->uuid,
            'operator_status' => 'SUCCESSFUL',
            'provider_ref' => 'FIN-'.$payment->uuid,
            'reported_amount' => 50,
            'reported_currency' => 'XOF',
        ]);
        $this->assertSame(1, DB::table('payment_reconciliation_observations')->count());
        Event::assertDispatchedTimes(PaymentReconciliationRequired::class, 1);
    }

    public function test_target_becoming_paid_or_waived_also_requires_reconciliation(): void
    {
        foreach ([StudentFeeStatus::Paid, StudentFeeStatus::Waived] as $status) {
            [$enrollment, $other] = $this->fixture(100);
            $target = StudentFee::factory()->create([
                'enrollment_id' => $enrollment->id,
                'amount_due' => 100,
                'amount_paid' => 0,
                'status' => StudentFeeStatus::Pending,
            ]);
            $payment = $this->momo($enrollment, 60, $target->id);
            $target->update([
                'amount_paid' => $status === StudentFeeStatus::Paid ? 100 : 0,
                'status' => $status,
            ]);

            $result = app(VerifiedMomoPayment::class)->confirm($payment, $this->evidence($payment));

            $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
            $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id, 'reason' => 'target_unavailable']);
            $this->assertSame(0, $other->fresh()->amount_paid);
            $this->assertSame(0, $payment->allocations()->count());
        }
    }

    public function test_balance_shrinking_after_success_does_not_leave_a_partial_credit(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 100, null);
        $fee->update(['amount_paid' => 60, 'status' => StudentFeeStatus::Partial]);

        $result = app(VerifiedMomoPayment::class)->confirm($payment, $this->evidence($payment));

        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
        $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id, 'reason' => 'insufficient_balance']);
        $this->assertDatabaseHas('payment_reconciliation_observations', ['case_id' => $result->reconciliationCaseId, 'reported_amount' => 100]);
        $this->assertSame(60, $fee->fresh()->amount_paid);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_conflicting_provider_reference_rolls_back_credit_and_preserves_proof(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);
        Payment::factory()->create(['provider_ref' => 'REFERENCE-DEJA-UTILISEE']);
        $evidence = new VerifiedPaymentEvidence($payment->uuid, 'REFERENCE-DEJA-UTILISEE', 50, 'XOF');

        $result = app(VerifiedMomoPayment::class)->confirm($payment, $evidence);

        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
        $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id, 'reason' => 'provider_reference_conflict']);
        $this->assertDatabaseHas('payment_reconciliation_observations', ['case_id' => $result->reconciliationCaseId, 'provider_ref' => 'REFERENCE-DEJA-UTILISEE']);
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_missing_or_mismatching_operator_evidence_cannot_credit_a_fee(): void
    {
        [$enrollment, $fee] = $this->fixture(1000);
        $examples = [
            ['different-reference', 40, 'XOF', 'operator_reference_mismatch'],
            [null, null, 'XOF', 'operator_evidence_incomplete'],
            [null, 40, null, 'operator_evidence_incomplete'],
            [null, 41, 'XOF', 'operator_amount_mismatch'],
            [null, 40, 'EUR', 'operator_currency_mismatch'],
        ];
        foreach ($examples as [$reference, $amount, $currency, $reason]) {
            $payment = $this->momo($enrollment, 40, null);
            $evidence = new VerifiedPaymentEvidence($reference ?? $payment->uuid, 'provider', $amount, $currency);
            $result = app(VerifiedMomoPayment::class)->confirm($payment, $evidence);
            $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
            $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id, 'reason' => $reason]);
            $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
            $this->assertSame(0, $payment->allocations()->count());
        }
        $this->assertSame(0, $fee->fresh()->amount_paid);
    }

    public function test_legacy_momo_without_recorded_intent_is_not_assumed_to_be_automatic(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = Payment::factory()->create([
            'method' => 'momo', 'enrollment_id' => $enrollment->id,
            'status' => PaymentStatus::Pending, 'amount' => 50,
        ]);

        $result = app(VerifiedMomoPayment::class)->confirm($payment, $this->evidence($payment));

        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
        $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id, 'reason' => 'intent_unknown']);
        $this->assertSame(0, $fee->fresh()->amount_paid);
    }

    public function test_a_new_success_after_failed_or_cancelled_does_not_remain_a_false_failure(): void
    {
        foreach ([PaymentStatus::Failed, PaymentStatus::Cancelled] as $previous) {
            [$enrollment, $fee] = $this->fixture(100);
            $payment = $this->momo($enrollment, 50, null);
            $payment->update(['status' => $previous]);

            $result = app(VerifiedMomoPayment::class)->confirm($payment, $this->evidence($payment));

            $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
            $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
            $this->assertSame(0, $fee->fresh()->amount_paid);
            $this->assertDatabaseHas('payment_reconciliation_cases', [
                'payment_id' => $payment->id, 'reason' => 'terminal_payment', 'previous_payment_status' => $previous->value,
            ]);
        }
    }

    public function test_success_for_a_different_reference_does_not_change_a_failed_payment(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);
        $payment->update(['status' => PaymentStatus::Failed]);
        $evidence = new VerifiedPaymentEvidence('un-autre-paiement', 'ref', 50, 'XOF');

        $result = app(VerifiedMomoPayment::class)->confirm($payment, $evidence);

        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id, 'reason' => 'operator_reference_mismatch']);
    }

    public function test_operator_evidence_with_binary_text_is_preserved_without_credit(): void
    {
        $examples = [
            ['reference' => "bad\0uuid", 'provider' => 'ref', 'currency' => 'XOF'],
            ['reference' => null, 'provider' => "ref\0extra", 'currency' => 'XOF'],
            ['reference' => null, 'provider' => 'ref', 'currency' => "X\xffOF"],
        ];
        foreach ($examples as $example) {
            [$enrollment, $fee] = $this->fixture(100);
            $payment = $this->momo($enrollment, 50, null);
            $reference = $example['reference'] ?? $payment->uuid;
            $evidence = new VerifiedPaymentEvidence($reference, $example['provider'], 50, $example['currency']);

            $result = app(VerifiedMomoPayment::class)->confirm($payment, $evidence);
            $replay = app(VerifiedMomoPayment::class)->confirm($payment->fresh(), $evidence);

            $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
            $this->assertSame($result->reconciliationCaseId, $replay->reconciliationCaseId);
            $this->assertSame(1, DB::table('payment_reconciliation_observations')->where('case_id', $result->reconciliationCaseId)->count());
            $observation = DB::table('payment_reconciliation_observations')->where('case_id', $result->reconciliationCaseId)->sole();
            $this->assertSame('operator_evidence_invalid_text', $observation->reason);
            $raw = json_decode($observation->raw_text_base64, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($reference, base64_decode($raw['reference'], true));
            $this->assertSame($example['provider'], base64_decode($raw['provider_ref'], true));
            $this->assertSame($example['currency'], base64_decode($raw['currency'], true));
            $this->assertSame(0, $fee->fresh()->amount_paid);
            $this->assertSame(0, $payment->allocations()->count());
        }
    }

    public function test_provider_reference_too_long_is_preserved_without_credit(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);
        $reference = str_repeat('x', 256);
        $result = app(VerifiedMomoPayment::class)->confirm($payment, new VerifiedPaymentEvidence($payment->uuid, $reference, 50, 'XOF'));

        $this->assertSame(VerifiedPaymentResult::RECONCILIATION, $result->outcome);
        $this->assertDatabaseHas('payment_reconciliation_cases', ['payment_id' => $payment->id, 'reason' => 'provider_reference_too_long']);
        $this->assertDatabaseHas('payment_reconciliation_observations', ['case_id' => $result->reconciliationCaseId, 'provider_ref' => $reference]);
        $this->assertSame(0, $fee->fresh()->amount_paid);
    }

    public function test_distinct_evidence_is_preserved_without_reopening_or_reallocating_a_case(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);
        $first = new VerifiedPaymentEvidence($payment->uuid, 'ref-1', 49, 'XOF');
        $second = new VerifiedPaymentEvidence($payment->uuid, 'ref-2', 50, 'XOF');

        $one = app(VerifiedMomoPayment::class)->confirm($payment, $first);
        $two = app(VerifiedMomoPayment::class)->confirm($payment->fresh(), $second);

        $this->assertSame($one->reconciliationCaseId, $two->reconciliationCaseId);
        $this->assertSame(2, DB::table('payment_reconciliation_observations')->where('case_id', $one->reconciliationCaseId)->count());
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame(0, $payment->allocations()->count());
        try {
            app(PaymentAllocator::class)->allocate($payment->fresh());
            $this->fail('Le dossier en rapprochement devait bloquer le répartiteur direct.');
        } catch (PaymentAllocationException $exception) {
            $this->assertSame('reconciliation_required', $exception->reason);
        }
        $this->assertSame(0, $fee->fresh()->amount_paid);
    }

    public function test_recorded_intent_is_immutable_even_through_direct_sql(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, $fee->id);

        try {
            DB::transaction(fn () => DB::table('payments')->where('id', $payment->id)->update(['allocation_target_snapshot' => null]));
            $this->fail('La modification de la cible devait être refusée.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }
        $this->assertSame($fee->id, (int) $payment->fresh()->allocation_target_snapshot);
    }

    public function test_recording_an_intent_after_dispatch_is_rejected(): void
    {
        [$enrollment] = $this->fixture(100);
        $payment = Payment::factory()->create(['method' => 'momo', 'enrollment_id' => $enrollment->id, 'status' => PaymentStatus::Pending]);

        try {
            DB::transaction(fn () => app(PaymentAllocationIntent::class)->record($payment, null));
            $this->fail('Une intention tardive devait être refusée.');
        } catch (PaymentAllocationException $exception) {
            $this->assertSame('intent_conflict', $exception->reason);
        }
    }

    public function test_outer_rollback_cancels_case_proof_and_alert(): void
    {
        Event::fake([PaymentReconciliationRequired::class]);
        [$enrollment] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);

        try {
            DB::transaction(function () use ($payment): void {
                app(VerifiedMomoPayment::class)->confirm($payment, new VerifiedPaymentEvidence($payment->uuid, 'ref', 49, 'XOF'));
                Event::assertNotDispatched(PaymentReconciliationRequired::class);
                throw new \RuntimeException('rollback');
            });
            $this->fail('Le rollback était attendu.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('payment_reconciliation_cases')->count());
        $this->assertSame(0, DB::table('payment_reconciliation_observations')->count());
        Event::assertNotDispatched(PaymentReconciliationRequired::class);
    }

    public function test_open_reconciliation_cases_are_visible_in_the_read_only_operations_command(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);
        app(VerifiedMomoPayment::class)->confirm($payment, new VerifiedPaymentEvidence($payment->uuid, 'ref', 49, 'XOF'));

        $this->assertSame(0, Artisan::call('payments:reconciliations', ['--limit' => 20]));
        $output = Artisan::output();
        $this->assertStringContainsString($payment->uuid, $output);
        $this->assertStringContainsString('operator_amount_mismatch', $output);
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_migration_refuses_to_erase_recorded_intents_or_evidence(): void
    {
        [$enrollment] = $this->fixture(100);
        $payment = $this->momo($enrollment, 50, null);
        $migration = require database_path('migrations/2026_12_02_000002_create_payment_reconciliation.php');

        try {
            $migration->down();
            $this->fail('La suppression des preuves devait être refusée.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Rollback US-23 refusé', $exception->getMessage());
        }
        $this->assertTrue((bool) $payment->fresh()->allocation_intent_recorded);
        $this->assertTrue(Schema::hasTable('payment_reconciliation_cases'));
    }

    public function test_empty_reconciliation_migration_can_be_rolled_back_and_reapplied(): void
    {
        $migration = require database_path('migrations/2026_12_02_000002_create_payment_reconciliation.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('payment_reconciliation_cases'));
        $this->assertFalse(Schema::hasColumn('payments', 'allocation_intent_recorded'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('payment_reconciliation_cases'));
        $this->assertTrue(Schema::hasColumn('payments', 'allocation_intent_recorded'));
    }

    /** @return array{Enrollment, StudentFee} */
    private function fixture(int $amount): array
    {
        $enrollment = Enrollment::factory()->create();
        $fee = StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory()->create(['kind' => 'general'])->id,
            'amount_due' => $amount,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);

        return [$enrollment, $fee];
    }

    private function momo(Enrollment $enrollment, int $amount, ?int $target): Payment
    {
        return DB::transaction(function () use ($enrollment, $amount, $target): Payment {
            Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $attributes = [
                'enrollment_id' => $enrollment->id, 'method' => 'momo',
                'status' => PaymentStatus::Initiated, 'amount' => $amount, 'paid_at' => null,
            ];
            if (Schema::hasColumn('payments', 'target_student_fee_id')) {
                $attributes['target_student_fee_id'] = $target;
            }
            $payment = Payment::factory()->create($attributes);
            app(PaymentAllocationIntent::class)->record($payment, $target);
            $payment->update(['status' => PaymentStatus::Pending]);

            return $payment;
        });
    }

    private function evidence(Payment $payment): VerifiedPaymentEvidence
    {
        return new VerifiedPaymentEvidence($payment->uuid, 'FIN-'.$payment->uuid, $payment->amount, 'XOF');
    }
}
