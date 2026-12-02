<?php

namespace Tests\Unit;

use App\Models\Enrollment;
use App\Models\PaymentAllocation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class EnrollmentReenrollmentTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('statusProvider')]
    public function test_two_non_deleted_enrollments_for_the_same_student_and_year_are_rejected(string $status): void
    {
        $original = Enrollment::factory()->create(['status' => $status]);

        $this->assertUniqueViolation(fn () => $this->createForSameStudentAndYear($original));
        $this->assertDatabaseHas('enrollments', ['id' => $original->id, 'status' => $status, 'deleted_at' => null]);
    }

    public static function statusProvider(): array
    {
        return [
            'pending' => ['pending'],
            'confirmed' => ['confirmed'],
            'cancelled without soft deletion' => ['cancelled'],
        ];
    }

    public function test_soft_deleted_enrollment_allows_reenrollment_and_keeps_financial_history(): void
    {
        $allocation = PaymentAllocation::factory()->create();
        $original = Enrollment::query()->findOrFail($allocation->payment->enrollment_id);
        $original->delete();

        $replacement = $this->createForSameStudentAndYear($original);

        $this->assertNotSame($original->id, $replacement->id);
        $this->assertTrue(Enrollment::withTrashed()->findOrFail($original->id)->trashed());
        $this->assertDatabaseHas('enrollments', ['id' => $replacement->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('payments', ['id' => $allocation->payment_id, 'enrollment_id' => $original->id]);
        $this->assertDatabaseHas('student_fees', ['id' => $allocation->student_fee_id, 'enrollment_id' => $original->id]);
        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->id]);
    }

    public function test_restoration_is_rejected_while_a_replacement_exists(): void
    {
        $original = Enrollment::factory()->create();
        $original->delete();
        $replacement = $this->createForSameStudentAndYear($original);

        $this->assertUniqueViolation(fn () => $original->restore());
        $this->assertTrue(Enrollment::withTrashed()->findOrFail($original->id)->trashed());
        $this->assertDatabaseHas('enrollments', ['id' => $replacement->id, 'deleted_at' => null]);
    }

    public function test_restoration_succeeds_when_no_other_enrollment_is_active(): void
    {
        $original = Enrollment::factory()->create();
        $original->delete();

        $this->assertTrue($original->restore());
        $this->assertFalse(Enrollment::query()->findOrFail($original->id)->trashed());
    }

    public function test_rollback_with_duplicate_history_fails_without_removing_rows_or_the_partial_index(): void
    {
        $original = Enrollment::factory()->create();
        $original->delete();
        $replacement = $this->createForSameStudentAndYear($original);
        $replacement->delete();
        $current = $this->createForSameStudentAndYear($original);
        $migration = require database_path('migrations/2026_11_30_000002_allow_reenrollment_after_soft_deletion.php');

        try {
            $migration->down();
            $this->fail('Rollback must not remove records to recreate the original unique constraint.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('multiple historical enrollments', $exception->getMessage());
        }

        $this->assertTrue(Enrollment::withTrashed()->findOrFail($original->id)->trashed());
        $this->assertTrue(Enrollment::withTrashed()->findOrFail($replacement->id)->trashed());
        $this->assertDatabaseHas('enrollments', ['id' => $current->id, 'deleted_at' => null]);
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM pg_indexes WHERE schemaname = current_schema() AND tablename = 'enrollments' AND indexname = 'enrollments_student_year_active_unique'"));
        $this->assertUniqueViolation(fn () => $this->createForSameStudentAndYear($original));
    }

    public function test_rollback_and_reapplication_preserve_rows_when_history_has_no_duplicates(): void
    {
        $original = Enrollment::factory()->create();
        $original->delete();
        $migration = require database_path('migrations/2026_11_30_000002_allow_reenrollment_after_soft_deletion.php');

        $migration->down();
        $this->assertTrue(Enrollment::withTrashed()->findOrFail($original->id)->trashed());
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM pg_constraint WHERE conrelid = 'enrollments'::regclass AND conname = 'enrollments_student_id_academic_year_id_unique'"));
        $this->assertUniqueViolation(fn () => $this->createForSameStudentAndYear($original));

        $migration->up();
        $replacement = $this->createForSameStudentAndYear($original);
        $this->assertTrue(Enrollment::withTrashed()->findOrFail($original->id)->trashed());
        $this->assertDatabaseHas('enrollments', ['id' => $replacement->id, 'deleted_at' => null]);
    }

    private function createForSameStudentAndYear(Enrollment $original): Enrollment
    {
        return Enrollment::factory()->create([
            'student_id' => $original->student_id,
            'academic_year_id' => $original->academic_year_id,
            'class_id' => $original->class_id,
        ]);
    }

    private function assertUniqueViolation(callable $operation): void
    {
        try {
            // The savepoint leaves the surrounding PostgreSQL test transaction usable.
            DB::transaction($operation);
            $this->fail('A duplicate enrollment was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame('23505', $exception->errorInfo[0] ?? null);
        }
    }
}
