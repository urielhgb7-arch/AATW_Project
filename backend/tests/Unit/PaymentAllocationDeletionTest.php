<?php

namespace Tests\Unit;

use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PaymentAllocationDeletionTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }

    public function refreshDatabase(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        if (! app()->environment('testing') || $connection->getDriverName() !== 'pgsql' || ! preg_match('/(^test(_|$)|_test(ing)?$)/i', $database)) {
            throw new RuntimeException('PaymentAllocationDeletionTest requires the testing environment and a dedicated PostgreSQL database named test_* or *_test/*_testing.');
        }

        $this->refreshLaravelDatabase();
    }

    #[DataProvider('allocatedParentProvider')]
    public function test_allocated_parent_cannot_be_deleted(string $table, string $foreignKey, string $constraint): void
    {
        $allocation = PaymentAllocation::factory()->create();

        try {
            // A nested transaction creates a savepoint so PostgreSQL can recover from the rejected statement.
            DB::transaction(fn () => DB::table($table)->where('id', $allocation->getAttribute($foreignKey))->delete());
            $this->fail("The {$constraint} constraint did not prevent deletion.");
        } catch (QueryException $exception) {
            // 23503 (PostgreSQL ≤ 16) ou 23001 (versions récentes) : suppression refusée par la clé étrangère.
            $this->assertContains($exception->errorInfo[0] ?? null, ['23503', '23001']);
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }

        $this->assertAllocationAndParentsExist($allocation);
    }

    public static function allocatedParentProvider(): array
    {
        return [
            'payment' => ['payments', 'payment_id', 'payment_allocations_payment_id_foreign'],
            'student fee' => ['student_fees', 'student_fee_id', 'payment_allocations_student_fee_id_foreign'],
        ];
    }

    public function test_unallocated_parents_can_still_be_deleted(): void
    {
        $payment = Payment::factory()->create();
        $fee = StudentFee::factory()->create();

        $this->assertTrue($payment->delete());
        $this->assertTrue($fee->delete());
        $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
        $this->assertDatabaseMissing('student_fees', ['id' => $fee->id]);
    }

    public function test_migration_and_rollback_preserve_existing_rows_and_foreign_key_actions(): void
    {
        $allocation = PaymentAllocation::factory()->create();
        $migration = require database_path('migrations/2026_11_30_000001_restrict_payment_allocation_deletions.php');

        $this->assertDeleteActions('r');
        $this->assertAllocationAndParentsExist($allocation);

        $migration->down();
        $this->assertDeleteActions('c');
        $this->assertAllocationAndParentsExist($allocation);

        $migration->up();
        $this->assertDeleteActions('r');
        $this->assertAllocationAndParentsExist($allocation);
    }

    private function assertDeleteActions(string $expected): void
    {
        foreach (['payment_allocations_payment_id_foreign', 'payment_allocations_student_fee_id_foreign'] as $constraint) {
            $actual = DB::scalar(
                "SELECT confdeltype FROM pg_constraint WHERE conrelid = 'payment_allocations'::regclass AND conname = ?",
                [$constraint]
            );

            $this->assertSame($expected, (string) $actual);
        }
    }

    private function assertAllocationAndParentsExist(PaymentAllocation $allocation): void
    {
        $this->assertDatabaseHas('payments', ['id' => $allocation->payment_id]);
        $this->assertDatabaseHas('student_fees', ['id' => $allocation->student_fee_id]);
        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->id]);
    }
}
