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
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }

    public function refreshDatabase(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        if (getenv('US12_DISPOSABLE_TEST_DATABASE') !== 'yes' || app()->configurationIsCached() || ! app()->environment('testing') || $connection->getDriverName() !== 'pgsql' || ! preg_match('/(^test(_|$)|_test(ing)?$)/i', $database) || DB::scalar('SELECT current_database()') !== $database) {
            throw new \RuntimeException('SchemaTest requires explicit confirmation and a verified disposable PostgreSQL test database, with no configuration cache.');
        }

        $this->refreshLaravelDatabase();
    }

    #[DataProvider('modelProvider')]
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

    public function test_user_can_be_used_by_laravel_authentication(): void
    {
        $this->assertInstanceOf(AuthenticatableContract::class, User::factory()->make());
    }

    public function test_socle_user_columns_and_authentication_tables_are_preserved(): void
    {
        $this->assertTrue(Schema::hasColumns('users', [
            'name', 'email', 'password', 'remember_token', 'email_verified_at', 'phone', 'role',
        ]));
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasTable('sessions'));
    }

    public function test_user_keeps_hashed_password_notifications_and_hidden_credentials(): void
    {
        $user = User::factory()->create([
            'password' => 'test-password',
            'remember_token' => 'test-remember-token',
        ]);

        $this->assertTrue(Hash::check('test-password', $user->refresh()->password));
        $this->assertNotSame('test-password', $user->password);
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
        $this->assertTrue(method_exists($user, 'notify'));
        $this->assertFalse($user->isFillable('role'));
        $this->assertFalse($user->isFillable('email_verified_at'));
    }

    public function test_user_role_cannot_be_changed_through_mass_assignment(): void
    {
        $user = User::factory()->create(['role' => 'guardian']);

        $user->update(['name' => 'Updated name', 'role' => 'admin']);

        $this->assertSame('Updated name', $user->refresh()->name);
        $this->assertSame('guardian', $user->role);
    }

    public function test_multiple_users_can_have_no_phone(): void
    {
        User::factory()->count(2)->create(['phone' => null]);

        $this->assertSame(2, User::query()->whereNull('phone')->count());
    }

    public function test_user_phone_is_unique_when_present(): void
    {
        User::factory()->create(['phone' => '+2290102030405']);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create(['phone' => '+2290102030405']);
    }

    #[DataProvider('supportedRoleProvider')]
    public function test_supported_user_roles_are_persisted(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->assertSame($role, $user->refresh()->role);
    }

    public static function supportedRoleProvider(): array
    {
        return [
            'admin' => ['admin'],
            'accountant' => ['accountant'],
            'secretary' => ['secretary'],
            'guardian' => ['guardian'],
        ];
    }

    public function test_user_factory_retains_unverified_state_and_guardian_factory_uses_guardian_role(): void
    {
        $user = User::factory()->unverified()->create();
        $guardian = Guardian::factory()->create();

        $this->assertNull($user->email_verified_at);
        $this->assertContains($user->role, ['admin', 'accountant', 'secretary', 'guardian']);
        $this->assertSame('guardian', $guardian->user->role);
    }

    public function test_rolling_back_our_user_migration_preserves_the_socle_user(): void
    {
        $user = User::factory()->create();
        $migration = require database_path('migrations/2026_11_25_0001_create_users_table.php');

        $migration->down();

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertFalse(Schema::hasColumn('users', 'phone'));
        $this->assertFalse(Schema::hasColumn('users', 'role'));
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email]);
    }

    public function test_student_guardian_relation_uses_the_pivot(): void
    {
        $student = Student::factory()
            ->has(Guardian::factory()->count(2), 'guardians')
            ->create();

        $this->assertCount(2, $student->guardians);
        $this->assertContainsOnlyInstancesOf(Guardian::class, $student->guardians);
    }

    public function test_guardian_student_pivot_can_be_updated_and_deleted(): void
    {
        $link = GuardianStudent::factory()->create(['relationship' => 'father']);
        $keys = [
            'guardian_id' => $link->guardian_id,
            'student_id' => $link->student_id,
        ];

        $link->update(['relationship' => 'mother']);
        $this->assertDatabaseHas('guardian_student', $keys + ['relationship' => 'mother']);

        $link->delete();
        $this->assertDatabaseMissing('guardian_student', $keys);
    }

    public function test_student_can_have_multiple_guardians_and_one_payer(): void
    {
        $student = Student::factory()->create();

        GuardianStudent::factory()->count(2)->create(['student_id' => $student->id]);
        GuardianStudent::factory()->payer()->create(['student_id' => $student->id]);

        $this->assertCount(3, $student->guardians);
        $this->assertSame(1, GuardianStudent::query()
            ->where('student_id', $student->id)
            ->where('is_payer', true)
            ->count());
    }

    public function test_only_one_payer_per_student_is_allowed(): void
    {
        $student = Student::factory()->create();

        GuardianStudent::factory()->payer()->create([
            'student_id' => $student->id,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('guardian_student_one_payer_unique');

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

    public function test_enrollment_factory_uses_a_class_in_the_same_academic_year(): void
    {
        $enrollment = Enrollment::factory()->create();
        $year = AcademicYear::factory()->create();
        $enrollmentWithYear = Enrollment::factory()->for($year, 'academicYear')->create();

        $this->assertSame($enrollment->academic_year_id, $enrollment->schoolClass->academic_year_id);
        $this->assertSame($year->id, $enrollmentWithYear->schoolClass->academic_year_id);
    }

    public function test_school_class_enrollments_use_class_id(): void
    {
        $year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $otherClass = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $first = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $second = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $other = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $otherClass->id]);

        $this->assertEqualsCanonicalizing([$first->id, $second->id], $class->enrollments()->pluck('id')->all());
        $this->assertNotContains($other->id, $class->enrollments->modelKeys());
        $this->assertSame($class->id, $first->schoolClass->id);
    }

    public function test_payment_allocation_links_a_payment_to_a_fee(): void
    {
        $allocation = PaymentAllocation::factory()->create();

        $this->assertInstanceOf(Payment::class, $allocation->payment);
        $this->assertInstanceOf(StudentFee::class, $allocation->studentFee);
    }

    public function test_allocation_factory_uses_a_fee_from_the_payment_enrollment(): void
    {
        $allocation = PaymentAllocation::factory()->create();
        $payment = Payment::factory()->create();
        $allocationWithPayment = PaymentAllocation::factory()->for($payment, 'payment')->create();

        $this->assertSame($allocation->payment->enrollment_id, $allocation->studentFee->enrollment_id);
        $this->assertSame($payment->enrollment_id, $allocationWithPayment->studentFee->enrollment_id);
    }

    public function test_only_one_academic_year_can_be_current(): void
    {
        AcademicYear::factory()->create(['is_current' => true]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('academic_years_one_current_unique');

        AcademicYear::factory()->create(['is_current' => true]);
    }

    public function test_current_academic_year_can_be_switched_transactionally(): void
    {
        $first = AcademicYear::factory()->create(['is_current' => true]);
        $next = AcademicYear::factory()->create(['is_current' => false]);

        DB::transaction(function () use ($first, $next): void {
            $first->update(['is_current' => false]);
            $next->update(['is_current' => true]);
        });

        $this->assertFalse($first->refresh()->is_current);
        $this->assertTrue($next->refresh()->is_current);
        $this->assertSame(1, AcademicYear::query()->where('is_current', true)->count());
    }

    #[DataProvider('validPercentageProvider')]
    public function test_installment_percentage_preserves_decimal_values(string $input, string $expected): void
    {
        $plan = InstallmentPlan::factory()->create(['percentage' => $input]);

        $this->assertSame($expected, $plan->refresh()->percentage);
    }

    public static function validPercentageProvider(): array
    {
        return [
            'minimum positive percentage' => ['0.01', '0.01'],
            'fraction below one percent' => ['0.99', '0.99'],
            'two decimal places' => ['33.33', '33.33'],
            'one decimal place' => ['50.5', '50.50'],
            'maximum whole percentage' => ['100', '100.00'],
        ];
    }

    public function test_installment_percentages_sum_exactly_in_postgresql(): void
    {
        $year = AcademicYear::factory()->create();

        foreach (['33.33', '33.33', '33.34'] as $index => $percentage) {
            InstallmentPlan::factory()->create([
                'academic_year_id' => $year->id,
                'level' => '6e',
                'rank' => $index + 1,
                'percentage' => $percentage,
            ]);
        }

        $result = DB::selectOne(
            'SELECT SUM(percentage)::text AS total FROM installment_plans WHERE academic_year_id = ? AND level = ?',
            [$year->id, '6e']
        );

        $this->assertSame('100.00', $result->total);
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

    #[DataProvider('invalidValuesProvider')]
    public function test_database_rejects_invalid_values(string $modelClass, array $attributes, string $constraint): void
    {
        try {
            $modelClass::factory()->create($attributes);
            $this->fail("The {$constraint} constraint did not reject the invalid value.");
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->errorInfo[0] ?? null);
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }
    }

    public static function invalidValuesProvider(): array
    {
        return [
            'class capacity' => [SchoolClass::class, ['capacity' => 0], 'classes_capacity_positive'],
            'fee schedule amount' => [FeeSchedule::class, ['amount' => -1], 'fee_schedules_amount_non_negative'],
            'installment rank' => [InstallmentPlan::class, ['rank' => 0], 'installment_plans_rank_positive'],
            'installment percentage too low' => [InstallmentPlan::class, ['percentage' => 0], 'installment_plans_percentage_range'],
            'installment percentage negative' => [InstallmentPlan::class, ['percentage' => '-0.01'], 'installment_plans_percentage_range'],
            'installment percentage too high' => [InstallmentPlan::class, ['percentage' => '100.01'], 'installment_plans_percentage_range'],
            'installment percentage has three decimals' => [InstallmentPlan::class, ['percentage' => '33.333'], 'installment_plans_percentage_precision'],
            'installment percentage has extra trailing precision' => [InstallmentPlan::class, ['percentage' => '33.330'], 'installment_plans_percentage_precision'],
            'installment percentage is too precise near zero' => [InstallmentPlan::class, ['percentage' => '0.001'], 'installment_plans_percentage_precision'],
            'unrecognized user role' => [User::class, ['role' => 'comptable'], 'users_role_valid'],
            'enrollment discount' => [Enrollment::class, ['discount_amount' => -1], 'enrollments_discount_non_negative'],
            'student fee rank' => [StudentFee::class, ['installment_rank' => 0], 'student_fees_rank_positive'],
            'student fee amount due' => [StudentFee::class, ['amount_due' => -1], 'student_fees_due_non_negative'],
            'student fee amount paid' => [StudentFee::class, ['amount_paid' => -1], 'student_fees_paid_non_negative'],
            'payment amount' => [Payment::class, ['amount' => -1], 'payments_amount_non_negative'],
            'allocation amount' => [PaymentAllocation::class, ['amount' => 0], 'payment_allocations_amount_positive'],
            'refund amount' => [Refund::class, ['amount' => 0], 'refunds_amount_positive'],
        ];
    }

    public function test_nullable_and_zero_values_are_allowed_where_expected(): void
    {
        $class = SchoolClass::factory()->create(['capacity' => null]);
        $schedule = FeeSchedule::factory()->create(['amount' => 0]);
        $fee = StudentFee::factory()->create([
            'installment_rank' => null,
            'amount_due' => 0,
            'amount_paid' => 0,
        ]);
        $payment = Payment::factory()->create(['amount' => 0]);

        $this->assertNull($class->refresh()->capacity);
        $this->assertSame(0, $schedule->refresh()->amount);
        $this->assertNull($fee->refresh()->installment_rank);
        $this->assertSame(0, $fee->amount_due);
        $this->assertSame(0, $fee->amount_paid);
        $this->assertSame(0, $payment->refresh()->amount);
    }

    public function test_notification_log_factory_reuses_the_given_template(): void
    {
        $template = NotificationTemplate::factory()->create();
        $log = NotificationLog::factory()->create([
            'template_key' => $template->key,
            'channel' => $template->channel,
        ]);

        $this->assertSame(1, NotificationTemplate::query()->count());
        $this->assertSame($template->id, $log->template->id);
        $this->assertTrue($template->logs->contains($log));
    }

    public function test_audit_log_subject_is_polymorphic(): void
    {
        $log = AuditLog::factory()->create();

        $this->assertInstanceOf(Payment::class, $log->subject);
    }
}
