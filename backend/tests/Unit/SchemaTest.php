<?php

namespace Tests\Unit;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\StudentFeeStatus;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\InstallmentPlan;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @dataProvider modelProvider
     */
    public function test_each_model_has_a_working_factory(string $modelClass): void
    {
        $model = $modelClass::factory()->create();

        $this->assertInstanceOf($modelClass, $model);
        $this->assertTrue($model->exists);
    }

    public static function modelProvider(): array
    {
        return [
            [User::class],
            [AcademicYear::class],
            [SchoolClass::class],
            [Student::class],
            [Guardian::class],
            [GuardianStudent::class],
            [FeeType::class],
            [FeeSchedule::class],
            [InstallmentPlan::class],
            [Enrollment::class],
            [StudentFee::class],
            [Payment::class],
            [PaymentAllocation::class],
            [Refund::class],
            [NotificationTemplate::class],
            [NotificationLog::class],
            [AuditLog::class],
        ];
    }

    public function test_student_guardian_relation_uses_the_pivot(): void
    {
        $student = Student::factory()
            ->has(Guardian::factory()->count(2), 'guardians')
            ->create();

        $this->assertCount(2, $student->guardians);
        $this->assertContainsOnlyInstancesOf(Guardian::class, $student->guardians);
    }

    public function test_only_one_payer_per_student_is_allowed(): void
    {
        $student = Student::factory()->create();

        GuardianStudent::factory()->payer()->create([
            'student_id' => $student->id,
        ]);

        $this->expectException(QueryException::class);

        GuardianStudent::factory()->payer()->create([
            'student_id' => $student->id,
        ]);
    }

    public function test_enrollment_links_fees_and_payments(): void
    {
        $enrollment = Enrollment::factory()
            ->has(StudentFee::factory()->count(2), 'studentFees')
            ->has(Payment::factory()->count(1), 'payments')
            ->create();

        $this->assertCount(2, $enrollment->studentFees);
        $this->assertCount(1, $enrollment->payments);
    }

    public function test_payment_allocation_links_a_payment_to_a_fee(): void
    {
        $allocation = PaymentAllocation::factory()->create();

        $this->assertInstanceOf(Payment::class, $allocation->payment);
        $this->assertInstanceOf(StudentFee::class, $allocation->studentFee);
    }

    public function test_statuses_are_cast_to_enums(): void
    {
        $fee = StudentFee::factory()->create();
        $payment = Payment::factory()->create();
        $refund = Refund::factory()->create();

        $this->assertInstanceOf(StudentFeeStatus::class, $fee->status);
        $this->assertInstanceOf(PaymentStatus::class, $payment->status);
        $this->assertInstanceOf(RefundStatus::class, $refund->status);
    }

    public function test_audit_log_subject_is_polymorphic(): void
    {
        $log = AuditLog::factory()->create();

        $this->assertInstanceOf(Payment::class, $log->subject);
    }
}
