<?php

namespace Tests\Feature;

use App\Enums\StudentFeeStatus;
use App\Jobs\MarkOverdueFees;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use App\Services\Fees\OverdueFeeService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class MarkOverdueFeesTest extends TestCase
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
        Carbon::setTestNow('2027-01-01 23:30:00 UTC');
        CarbonImmutable::setTestNow('2027-01-01 23:30:00 UTC');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function fee(Enrollment $enrollment, FeeType $type, array $attributes = []): StudentFee
    {
        return StudentFee::factory()->create(array_merge([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => $type->id,
            'installment_rank' => null,
            'amount_due' => 100,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
            'due_date' => '2027-01-01',
        ], $attributes));
    }

    public function test_dates_categories_balances_and_excluded_enrollments(): void
    {
        $e = Enrollment::factory()->create();
        $types = collect(['registration', 'tuition', 'general'])->map(fn ($kind) => FeeType::factory()->create(['kind' => $kind]));
        $past = $types->map(fn ($type) => $this->fee($e, $type));
        $partial = $this->fee($e, $types[1], ['amount_paid' => 40, 'status' => StudentFeeStatus::Partial]);
        $today = $this->fee($e, $types[1], ['due_date' => '2027-01-02']);
        $future = $this->fee($e, $types[1], ['due_date' => '2027-01-03']);
        $none = $this->fee($e, $types[1], ['due_date' => null]);
        $paid = $this->fee($e, $types[1], ['amount_paid' => 100, 'status' => StudentFeeStatus::Paid]);
        $waived = $this->fee($e, $types[1], ['status' => StudentFeeStatus::Waived]);
        $overdue = $this->fee($e, $types[1], ['status' => StudentFeeStatus::Overdue]);
        $zero = $this->fee($e, $types[1], ['amount_due' => 0]);
        $cancelled = $this->fee(Enrollment::factory()->create(['status' => 'cancelled']), $types[1]);
        $deletedEnrollment = Enrollment::factory()->create();
        $deletedEnrollment->delete();
        $deleted = $this->fee($deletedEnrollment, $types[1]);
        $payment = Payment::factory()->create(['enrollment_id' => $e->id, 'amount' => 40]);
        $allocation = PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $partial->id, 'amount' => 40]);

        $result = app(OverdueFeeService::class)->run();
        $this->assertSame('2027-01-02', $result['business_date']);
        $this->assertSame(4, $result['updated']);
        foreach ($past as $fee) {
            $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
        }
        $this->assertSame(StudentFeeStatus::Overdue, $partial->fresh()->status);
        $this->assertSame(40, $partial->fresh()->amount_paid);
        $this->assertSame(100, $partial->fresh()->amount_due);
        $this->assertSame(40, $allocation->fresh()->amount);
        foreach ([$today, $future, $none, $zero, $cancelled, $deleted] as $fee) {
            $this->assertSame(StudentFeeStatus::Pending, $fee->fresh()->status);
        }
        $this->assertSame(StudentFeeStatus::Paid, $paid->fresh()->status);
        $this->assertSame(StudentFeeStatus::Waived, $waived->fresh()->status);
        $this->assertSame(StudentFeeStatus::Overdue, $overdue->fresh()->status);
    }

    public function test_anomalies_are_not_hidden_by_a_balance_filter_and_job_fails_after_other_lines(): void
    {
        $e = Enrollment::factory()->create();
        $type = FeeType::factory()->create();
        $valid = $this->fee($e, $type);
        $invalid = $this->fee($e, $type, ['amount_paid' => 100]);
        $invalidPartial = $this->fee($e, $type, ['status' => StudentFeeStatus::Partial, 'amount_paid' => 0]);
        try {
            app(MarkOverdueFees::class)->handle(app(OverdueFeeService::class));
            $this->fail('Les anomalies doivent rendre le job incomplet.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('incomplete', $exception->getMessage());
        }
        $this->assertSame(StudentFeeStatus::Overdue, $valid->fresh()->status);
        $this->assertSame(StudentFeeStatus::Pending, $invalid->fresh()->status);
        $this->assertSame(StudentFeeStatus::Partial, $invalidPartial->fresh()->status);
        $result = app(OverdueFeeService::class)->run();
        $this->assertSame(2, $result['anomalies']);
        $this->assertSame(0, $result['updated']);
    }

    public function test_more_than_one_chunk_and_second_run_are_idempotent_and_audited(): void
    {
        $enrollment = Enrollment::factory()->create();
        $type = FeeType::factory()->create();
        StudentFee::factory()->count(205)->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id, 'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 0, 'status' => StudentFeeStatus::Pending, 'due_date' => '2026-12-31']);
        $first = app(OverdueFeeService::class)->run();
        $audits = AuditLog::query()->where('subject_type', StudentFee::class)->where('action', 'updated')->count();
        $second = app(OverdueFeeService::class)->run();
        $this->assertSame(205, $first['updated']);
        $this->assertSame(0, $second['updated']);
        $this->assertSame(205, $audits);
        $this->assertSame($audits, AuditLog::query()->where('subject_type', StudentFee::class)->where('action', 'updated')->count());
    }

    public function test_rescheduling_recalculates_immediately_without_changing_amounts(): void
    {
        $enrollment = Enrollment::factory()->create();
        $type = FeeType::factory()->create();
        $unpaid = $this->fee($enrollment, $type, ['status' => StudentFeeStatus::Overdue]);
        $partial = $this->fee($enrollment, $type, ['status' => StudentFeeStatus::Overdue, 'amount_paid' => 40]);
        $settled = $this->fee($enrollment, $type, ['status' => StudentFeeStatus::Paid, 'amount_paid' => 100]);
        $waived = $this->fee($enrollment, $type, ['status' => StudentFeeStatus::Waived]);
        $service = app(OverdueFeeService::class);
        $service->reschedule($unpaid->id, '2027-01-02');
        $service->reschedule($partial->id, null);
        $service->reschedule($settled->id, '2027-01-10');
        $service->reschedule($waived->id, '2027-01-10');
        $this->assertSame(StudentFeeStatus::Pending, $unpaid->fresh()->status);
        $this->assertSame(StudentFeeStatus::Partial, $partial->fresh()->status);
        $this->assertNull($partial->fresh()->due_date);
        $this->assertSame(40, $partial->fresh()->amount_paid);
        $this->assertSame(100, $partial->fresh()->amount_due);
        $this->assertSame(StudentFeeStatus::Paid, $settled->fresh()->status);
        $this->assertSame(StudentFeeStatus::Waived, $waived->fresh()->status);
        $service->reschedule($unpaid->id, '2026-12-31');
        $this->assertSame(StudentFeeStatus::Overdue, $unpaid->fresh()->status);
        $auditCount = AuditLog::query()->where('subject_type', StudentFee::class)->where('subject_id', $unpaid->id)->where('action', 'updated')->count();
        $service->reschedule($unpaid->id, '2026-12-31');
        $this->assertSame($auditCount, AuditLog::query()->where('subject_type', StudentFee::class)->where('subject_id', $unpaid->id)->where('action', 'updated')->count());
    }

    public function test_rescheduling_preserves_cancelled_or_deleted_enrollment_status(): void
    {
        $cancelled = Enrollment::factory()->create(['status' => 'cancelled']);
        $deleted = Enrollment::factory()->create();
        $deleted->delete();
        $type = FeeType::factory()->create();
        foreach ([$cancelled, $deleted] as $enrollment) {
            $fee = $this->fee($enrollment, $type, ['status' => StudentFeeStatus::Overdue]);
            app(OverdueFeeService::class)->reschedule($fee->id, '2027-12-01');
            $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
            $this->assertSame('2027-12-01', $fee->fresh()->due_date->toDateString());
        }
    }

    public function test_invalid_dates_and_inconsistent_balances_are_rejected_without_changes(): void
    {
        $fee = $this->fee(Enrollment::factory()->create(), FeeType::factory()->create(), ['amount_paid' => 100]);
        foreach (['2027-02-30', '2027-01-03'] as $date) {
            try {
                app(OverdueFeeService::class)->reschedule($fee->id, $date);
                $this->fail('Le report invalide doit être refusé.');
            } catch (\InvalidArgumentException|RuntimeException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
            $this->assertSame('2027-01-01', $fee->fresh()->due_date->toDateString());
            $this->assertSame(StudentFeeStatus::Pending, $fee->fresh()->status);
            $this->assertSame(100, $fee->fresh()->amount_paid);
        }
    }

    public function test_unsafe_retry_after_is_refused_before_changing_fees(): void
    {
        $fee = $this->fee(Enrollment::factory()->create(), FeeType::factory()->create());
        config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 60]);
        try {
            app(MarkOverdueFees::class)->handle(app(OverdueFeeService::class));
            $this->fail('Le delai de file non sûr doit être refusé.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('retry_after', $exception->getMessage());
        }
        $this->assertSame(StudentFeeStatus::Pending, $fee->fresh()->status);
    }

    public function test_next_batch_keeps_the_original_business_date(): void
    {
        $enrollment = Enrollment::factory()->create();
        $type = FeeType::factory()->create();
        StudentFee::factory()->count(200)->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id, 'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 0, 'status' => StudentFeeStatus::Pending, 'due_date' => '2027-01-01']);
        $today = $this->fee($enrollment, $type, ['due_date' => '2027-01-02']);
        config(['queue.default' => 'database']);
        Queue::fake();
        app(MarkOverdueFees::class)->handle(app(OverdueFeeService::class));
        $next = Queue::pushed(MarkOverdueFees::class)->first();
        $this->assertNotNull($next);
        $this->assertSame('2027-01-02', $next->businessDate);
        $this->assertSame(200, $next->updated);
        CarbonImmutable::setTestNow('2028-01-01 23:30:00 UTC');
        $next->handle(app(OverdueFeeService::class));
        $this->assertSame(StudentFeeStatus::Pending, $today->fresh()->status);
    }

    public function test_dispatch_failure_can_be_retried_without_duplicate_updates(): void
    {
        $enrollment = Enrollment::factory()->create();
        $type = FeeType::factory()->create();
        StudentFee::factory()->count(205)->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id, 'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 0, 'status' => StudentFeeStatus::Pending, 'due_date' => '2027-01-01']);
        config(['queue.default' => 'database']);
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue unavailable'));
        try {
            app(MarkOverdueFees::class)->handle(app(OverdueFeeService::class));
            $this->fail('La panne de file doit être visible.');
        } catch (RuntimeException $exception) {
            $this->assertSame('queue unavailable', $exception->getMessage());
        }
        $this->assertSame(200, StudentFee::query()->where('status', StudentFeeStatus::Overdue->value)->count());
        $audits = AuditLog::query()->where('subject_type', StudentFee::class)->where('action', 'updated')->count();
        config(['queue.default' => 'sync']);
        app(MarkOverdueFees::class)->handle(app(OverdueFeeService::class));
        $this->assertSame(205, StudentFee::query()->where('status', StudentFeeStatus::Overdue->value)->count());
        $this->assertSame($audits + 5, AuditLog::query()->where('subject_type', StudentFee::class)->where('action', 'updated')->count());
    }

    public function test_schedule_is_due_at_midnight_benin_and_dispatches_job(): void
    {
        $events = collect(app(Schedule::class)->events());
        $event = $events->first(fn ($event) => str_contains($event->description ?? '', MarkOverdueFees::class));
        $this->assertNotNull($event);
        Carbon::setTestNow('2027-01-01 23:00:00 UTC');
        $this->assertTrue($event->isDue(app()));
        Queue::fake();
        $event->run(app());
        Queue::assertPushed(MarkOverdueFees::class);
        Carbon::setTestNow('2027-01-02 00:00:00 UTC');
        $this->assertFalse($event->isDue(app()));
    }
}
