<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use App\Services\Payments\PaymentAllocationException;
use App\Services\Payments\PaymentAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class PaymentAllocatorTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-01-01 12:00:00 UTC');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_target_is_served_first_then_registration_and_other_open_fees(): void
    {
        $enrollment = Enrollment::factory()->create();
        $registration = $this->fee($enrollment, 'registration', 10000, '2027-01-01');
        $target = $this->fee($enrollment, 'general', 5000, '2027-02-01');
        $tuition = $this->fee($enrollment, 'tuition', 20000, '2027-03-01');
        $payment = $this->payment($enrollment, 17000);

        $allocations = app(PaymentAllocator::class)->allocate($payment, $target->id, 'PROVIDER-001');

        $this->assertSame([$target->id, $registration->id, $tuition->id], $allocations->pluck('student_fee_id')->all());
        $this->assertSame([5000, 10000, 2000], $allocations->pluck('amount')->all());
        $this->assertFee($target, 5000, StudentFeeStatus::Paid);
        $this->assertFee($registration, 10000, StudentFeeStatus::Paid);
        $this->assertFee($tuition, 2000, StudentFeeStatus::Partial);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertSame('PROVIDER-001', $payment->fresh()->provider_ref);
        $this->assertNotNull($payment->fresh()->paid_at);
    }

    public function test_automatic_order_pays_registration_then_oldest_date(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 10:00:00 UTC');
        $enrollment = Enrollment::factory()->create();
        $later = $this->fee($enrollment, 'tuition', 12000, '2026-03-01');
        $registration = $this->fee($enrollment, 'registration', 10000, null);
        $older = $this->fee($enrollment, 'general', 20000, '2026-02-01');
        $payment = $this->payment($enrollment, 17000);

        $allocations = app(PaymentAllocator::class)->allocate($payment);

        $this->assertSame([$registration->id, $older->id], $allocations->pluck('student_fee_id')->all());
        $this->assertSame(17000, $allocations->sum('amount'));
        $this->assertFee($registration, 10000, StudentFeeStatus::Paid);
        $this->assertFee($older, 7000, StudentFeeStatus::Partial);
        $this->assertFee($later, 0, StudentFeeStatus::Pending);
    }

    public function test_waived_and_fully_paid_lines_are_skipped_and_another_enrollment_is_untouched(): void
    {
        $enrollment = Enrollment::factory()->create();
        $waived = $this->fee($enrollment, 'registration', 5000, null, 0, StudentFeeStatus::Waived);
        $paid = $this->fee($enrollment, 'general', 8000, '2027-01-01', 8000, StudentFeeStatus::Paid);
        $open = $this->fee($enrollment, 'tuition', 10000, '2027-02-01');
        $other = $this->fee(Enrollment::factory()->create(), 'registration', 10000, '2026-01-01');
        $payment = $this->payment($enrollment, 10000);

        $allocations = app(PaymentAllocator::class)->allocate($payment);

        $this->assertSame([$open->id], $allocations->pluck('student_fee_id')->all());
        $this->assertFee($waived, 0, StudentFeeStatus::Waived);
        $this->assertFee($paid, 8000, StudentFeeStatus::Paid);
        $this->assertFee($open, 10000, StudentFeeStatus::Paid);
        $this->assertFee($other, 0, StudentFeeStatus::Pending);
    }

    public function test_benin_business_date_marks_only_dates_before_today_overdue(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 23:30:00 UTC');
        $enrollment = Enrollment::factory()->create();
        $yesterday = $this->fee($enrollment, 'tuition', 100, '2026-01-01');
        $today = $this->fee($enrollment, 'general', 100, '2026-01-02');

        app(PaymentAllocator::class)->allocate($this->payment($enrollment, 50), $yesterday->id);
        app(PaymentAllocator::class)->allocate($this->payment($enrollment, 25), $today->id);

        $this->assertFee($yesterday, 50, StudentFeeStatus::Overdue);
        $this->assertFee($today, 25, StudentFeeStatus::Partial);
    }

    public function test_benin_business_date_does_not_depend_on_the_application_timezone(): void
    {
        $previousPhpTimezone = date_default_timezone_get();
        $previousAppTimezone = config('app.timezone');
        try {
            config(['app.timezone' => 'Pacific/Honolulu']);
            date_default_timezone_set('Pacific/Honolulu');
            CarbonImmutable::setTestNow('2026-01-01 23:30:00 UTC');
            $enrollment = Enrollment::factory()->create();
            $expired = $this->fee($enrollment, 'tuition', 100, '2026-01-01');
            $dueToday = $this->fee($enrollment, 'general', 100, '2026-01-02');

            app(PaymentAllocator::class)->allocate($this->payment($enrollment, 30), $expired->id);
            app(PaymentAllocator::class)->allocate($this->payment($enrollment, 30), $dueToday->id);

            $this->assertFee($expired, 30, StudentFeeStatus::Overdue);
            $this->assertFee($dueToday, 30, StudentFeeStatus::Partial);
        } finally {
            date_default_timezone_set($previousPhpTimezone);
            config(['app.timezone' => $previousAppTimezone]);
        }
    }

    public function test_partial_payment_keeps_an_expired_fee_overdue_then_full_payment_marks_it_paid(): void
    {
        CarbonImmutable::setTestNow('2026-01-03 12:00:00 UTC');
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'tuition', 100, '2026-01-01', 20, StudentFeeStatus::Overdue);

        app(PaymentAllocator::class)->allocate($this->payment($enrollment, 30));
        $this->assertFee($fee, 50, StudentFeeStatus::Overdue);
        app(PaymentAllocator::class)->allocate($this->payment($enrollment, 50));
        $this->assertFee($fee, 100, StudentFeeStatus::Paid);
    }

    public function test_largest_postgresql_integer_is_allocated_without_float_or_overflow(): void
    {
        $enrollment = Enrollment::factory()->create();
        $first = $this->fee($enrollment, 'registration', 2147483647, null);
        $second = $this->fee($enrollment, 'tuition', 2147483647, null);
        $payment = $this->payment($enrollment, 2147483647);

        $allocations = app(PaymentAllocator::class)->allocate($payment);

        $this->assertSame(2147483647, $allocations->sum('amount'));
        $this->assertFee($first, 2147483647, StudentFeeStatus::Paid);
        $this->assertFee($second, 0, StudentFeeStatus::Pending);
    }

    public function test_unavailable_or_foreign_target_never_causes_automatic_fallback(): void
    {
        $enrollment = Enrollment::factory()->create();
        $available = $this->fee($enrollment, 'registration', 10000, null);
        $waived = $this->fee($enrollment, 'general', 5000, null, 0, StudentFeeStatus::Waived);
        $paid = $this->fee($enrollment, 'general', 5000, null, 5000, StudentFeeStatus::Paid);
        $foreign = $this->fee(Enrollment::factory()->create(), 'general', 5000, null);

        foreach ([$waived->id, $paid->id, $foreign->id, 999999999] as $target) {
            $payment = $this->payment($enrollment, 1000);
            $this->expectAllocationFailure($payment, 'target_unavailable', $target);
            $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
            $this->assertSame(0, $payment->allocations()->count());
        }

        $this->assertFee($available, 0, StudentFeeStatus::Pending);
        $this->assertFee($foreign, 0, StudentFeeStatus::Pending);
    }

    public function test_insufficient_balance_does_not_record_a_partial_allocation_or_success(): void
    {
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'registration', 10000, null);
        $payment = $this->payment($enrollment, 10001);

        $this->expectAllocationFailure($payment, 'insufficient_balance');

        $this->assertFee($fee, 0, StudentFeeStatus::Pending);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertNull($payment->fresh()->paid_at);
        $this->assertSame(0, $payment->allocations()->count());
    }

    public function test_no_fees_or_zero_payment_is_rejected_without_changes(): void
    {
        $enrollment = Enrollment::factory()->create();
        $withoutFees = $this->payment($enrollment, 1);
        $this->expectAllocationFailure($withoutFees, 'insufficient_balance');
        $this->assertSame(PaymentStatus::Pending, $withoutFees->fresh()->status);

        $this->fee($enrollment, 'general', 10000, null);
        $zero = $this->payment($enrollment, 0);
        $this->expectAllocationFailure($zero, 'invalid_amount');
        $this->assertSame(PaymentStatus::Pending, $zero->fresh()->status);
    }

    public function test_inconsistent_balance_or_status_is_reported_instead_of_hidden(): void
    {
        $enrollment = Enrollment::factory()->create();
        $valid = $this->fee($enrollment, 'registration', 10000, null);
        $invalid = $this->fee($enrollment, 'tuition', 100, null, 101, StudentFeeStatus::Partial);
        $payment = $this->payment($enrollment, 1000);

        $this->expectAllocationFailure($payment, 'invalid_fee_balance');
        $this->assertFee($valid, 0, StudentFeeStatus::Pending);
        $this->assertSame(101, $invalid->fresh()->amount_paid);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_zero_due_line_is_not_credited(): void
    {
        $enrollment = Enrollment::factory()->create();
        $zero = $this->fee($enrollment, 'registration', 0, null);
        $open = $this->fee($enrollment, 'general', 10, null);
        $payment = $this->payment($enrollment, 10);

        $allocations = app(PaymentAllocator::class)->allocate($payment);

        $this->assertSame([$open->id], $allocations->pluck('student_fee_id')->all());
        $this->assertFee($zero, 0, StudentFeeStatus::Pending);
        $this->assertFee($open, 10, StudentFeeStatus::Paid);
    }

    public function test_terminal_incompatible_payment_is_not_credited(): void
    {
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'general', 100, null);
        foreach ([PaymentStatus::Failed, PaymentStatus::Cancelled] as $status) {
            $payment = $this->payment($enrollment, 20, $status);
            $this->expectAllocationFailure($payment, 'terminal_payment');
            $this->assertSame($status, $payment->fresh()->status);
        }
        $this->assertFee($fee, 0, StudentFeeStatus::Pending);
    }

    public function test_failure_after_the_first_allocation_rolls_back_every_write(): void
    {
        $enrollment = Enrollment::factory()->create();
        $first = $this->fee($enrollment, 'registration', 30, null);
        $second = $this->fee($enrollment, 'tuition', 50, null);
        $payment = $this->payment($enrollment, 60);

        PaymentAllocation::creating(function (PaymentAllocation $allocation) use ($second): void {
            if ((int) $allocation->student_fee_id === $second->id) {
                throw new \RuntimeException('Échec injecté après la première affectation.');
            }
        });

        try {
            app(PaymentAllocator::class)->allocate($payment);
            $this->fail('Une erreur injectée était attendue.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Échec injecté après la première affectation.', $exception->getMessage());
        } finally {
            PaymentAllocation::flushEventListeners();
        }

        $this->assertFee($first, 0, StudentFeeStatus::Pending);
        $this->assertFee($second, 0, StudentFeeStatus::Pending);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertNull($payment->fresh()->paid_at);
    }

    public function test_an_outer_rollback_also_cancels_the_allocation_and_success(): void
    {
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'general', 100, null);
        $payment = $this->payment($enrollment, 40);

        try {
            DB::transaction(function () use ($payment): void {
                app(PaymentAllocator::class)->allocate($payment);
                throw new \RuntimeException('Annulation de la transaction appelante.');
            });
            $this->fail('Le rollback était attendu.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Annulation de la transaction appelante.', $exception->getMessage());
        }

        $this->assertFee($fee, 0, StudentFeeStatus::Pending);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_complete_replay_returns_existing_allocations_without_a_second_credit(): void
    {
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'general', 100, null);
        $payment = $this->payment($enrollment, 40);
        $first = app(PaymentAllocator::class)->allocate($payment);
        $paidAt = $payment->fresh()->paid_at;

        $second = app(PaymentAllocator::class)->allocate($payment->fresh());

        $this->assertSame($first->pluck('id')->all(), $second->pluck('id')->all());
        $this->assertSame(1, $payment->allocations()->count());
        $this->assertTrue($paidAt->equalTo($payment->fresh()->paid_at));
        $this->assertFee($fee, 40, StudentFeeStatus::Partial);
    }

    public function test_replay_after_refund_preserves_original_history_without_recrediting(): void
    {
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'general', 100, null);
        $payment = $this->payment($enrollment, 80);
        app(PaymentAllocator::class)->allocate($payment);

        // Simulation only: US-26 owns refund processing and its line detail.
        $fee->update(['amount_paid' => 40, 'status' => StudentFeeStatus::Partial]);
        $payment->update(['status' => PaymentStatus::Refunded]);
        $replayed = app(PaymentAllocator::class)->allocate($payment->fresh());

        $this->assertSame(80, $replayed->sum('amount'));
        $this->assertSame(1, $payment->allocations()->count());
        $this->assertFee($fee, 40, StudentFeeStatus::Partial);
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
    }

    public function test_final_payment_without_a_complete_allocation_is_not_repaired_automatically(): void
    {
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'general', 100, null);
        $payment = $this->payment($enrollment, 40, PaymentStatus::Succeeded);

        $this->expectAllocationFailure($payment, 'incomplete_allocation');
        $this->assertFee($fee, 0, StudentFeeStatus::Pending);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }

    public function test_pending_payment_with_existing_allocations_is_reported(): void
    {
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment, 'general', 100, null);
        $payment = $this->payment($enrollment, 40);
        PaymentAllocation::query()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => 10]);

        $this->expectAllocationFailure($payment, 'incomplete_allocation');
        $this->assertFee($fee, 0, StudentFeeStatus::Pending);
        $this->assertSame(1, $payment->allocations()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    private function fee(
        Enrollment $enrollment,
        string $kind,
        int $amountDue,
        ?string $dueDate,
        int $amountPaid = 0,
        StudentFeeStatus $status = StudentFeeStatus::Pending,
    ): StudentFee {
        $type = FeeType::factory()->create(['kind' => $kind]);

        return StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => $type->id,
            'amount_due' => $amountDue,
            'amount_paid' => $amountPaid,
            'due_date' => $dueDate,
            'status' => $status,
        ]);
    }

    private function payment(Enrollment $enrollment, int $amount, PaymentStatus $status = PaymentStatus::Pending): Payment
    {
        return Payment::factory()->create([
            'enrollment_id' => $enrollment->id,
            'method' => 'cash',
            'amount' => $amount,
            'status' => $status,
            'paid_at' => null,
        ]);
    }

    private function expectAllocationFailure(Payment $payment, string $reason, ?int $target = null): void
    {
        try {
            app(PaymentAllocator::class)->allocate($payment, $target);
            $this->fail('Une erreur de répartition était attendue.');
        } catch (PaymentAllocationException $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    private function assertFee(StudentFee $fee, int $paid, StudentFeeStatus $status): void
    {
        $fee->refresh();
        $this->assertSame($paid, $fee->amount_paid);
        $this->assertSame($status, $fee->status);
    }
}
