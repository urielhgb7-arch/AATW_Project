<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class OverdueStatsTest extends TestCase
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
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        CarbonImmutable::setTestNow('2027-01-01 23:30:00 UTC'); // 2 January in Porto-Novo
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function user(?string $role): User
    {
        $user = User::factory()->create(['role' => 'admin']);
        if ($role !== null) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function api(?User $user, string $query = '')
    {
        Auth::forgetGuards();
        $headers = $user ? ['Authorization' => 'Bearer '.$user->createToken('stats-test')->plainTextToken] : [];

        return $this->getJson('/api/v1/stats/overdue'.$query, $headers);
    }

    private function fee(Enrollment $enrollment, array $overrides = []): StudentFee
    {
        $fee = StudentFee::factory()->create(array_merge([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory(),
            'installment_rank' => null,
            'amount_due' => 100,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Overdue,
            'due_date' => '2026-12-30',
        ], $overrides));
        if ($fee->amount_paid > 0) {
            $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => $fee->amount_paid,
                'status' => PaymentStatus::Succeeded, 'paid_at' => '2026-12-29 09:00:00']);
            PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => $fee->amount_paid]);
        }

        return $fee;
    }

    public function test_real_tokens_enforce_strict_role_check_even_for_generic_permissions(): void
    {
        AcademicYear::factory()->create(['is_current' => true]);
        $this->api(null)->assertUnauthorized();
        foreach (['admin', 'accountant'] as $role) {
            $this->api($this->user($role))->assertOk();
        }
        foreach (['secretary', 'guardian', null] as $role) {
            $user = $this->user($role);
            $user->givePermissionTo(Permission::findOrCreate('viewAny', 'web'));
            $this->api($user)->assertForbidden();
        }
    }

    public function test_aggregates_by_enrollment_and_pages_without_counting_cancelled_or_deleted_enrollments(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $one = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $two = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $cancelled = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'cancelled']);
        $deleted = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $deleted->delete();
        $this->fee($one, ['amount_due' => 100, 'amount_paid' => 40, 'due_date' => '2026-12-29']);
        $this->fee($one, ['amount_due' => 80, 'amount_paid' => 0, 'due_date' => '2026-12-31']);
        $this->fee($two, ['amount_due' => 90, 'amount_paid' => 10, 'due_date' => '2026-12-30']);
        $this->fee($cancelled);
        $this->fee($deleted);
        $this->fee($one, ['status' => StudentFeeStatus::Waived]);
        $this->fee($one, ['status' => StudentFeeStatus::Pending]);
        $user = $this->user('accountant');

        $first = $this->api($user, '?per_page=1')->assertOk()->json();
        $this->assertSame(220, $first['total_overdue']);
        $this->assertSame(2, $first['students_count']);
        $this->assertSame(2, $first['meta']['total']);
        $this->assertSame(2, $first['meta']['last_page']);
        $this->assertSame($one->id, $first['data'][0]['enrollment_id']);
        $this->assertSame(140, $first['data'][0]['amount_overdue']);
        $this->assertSame('2026-12-29', $first['data'][0]['oldest_due_date']);
        $this->assertSame(4, $first['data'][0]['days_late']);

        $second = $this->api($user, '?per_page=1&page=2')->assertOk()->json();
        $this->assertSame(220, $second['total_overdue']);
        $this->assertSame($two->id, $second['data'][0]['enrollment_id']);
        $this->assertSame(80, $second['data'][0]['amount_overdue']);
        $empty = $this->api($user, '?per_page=1&page=4')->assertOk()->json();
        $this->assertSame([], $empty['data']);
        $this->assertSame(220, $empty['total_overdue']);
    }

    public function test_filters_current_year_class_and_validates_requests(): void
    {
        $current = AcademicYear::factory()->create(['is_current' => true]);
        $other = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $current->id]);
        $anotherClass = SchoolClass::factory()->create(['academic_year_id' => $current->id]);
        $otherClass = SchoolClass::factory()->create(['academic_year_id' => $other->id]);
        $this->fee(Enrollment::factory()->create(['academic_year_id' => $current->id, 'class_id' => $class->id]));
        $this->fee(Enrollment::factory()->create(['academic_year_id' => $current->id, 'class_id' => $anotherClass->id]), ['amount_due' => 200]);
        $this->fee(Enrollment::factory()->create(['academic_year_id' => $other->id, 'class_id' => $otherClass->id]), ['amount_due' => 300]);
        $user = $this->user('admin');

        $this->api($user)->assertOk()->assertJsonPath('total_overdue', 300);
        $this->api($user, '?class_id='.$class->id)->assertOk()->assertJsonPath('total_overdue', 100);
        $this->api($user, '?academic_year_id='.$other->id.'&class_id='.$otherClass->id)->assertOk()->assertJsonPath('total_overdue', 300);
        $this->api($user, '?class_id='.$otherClass->id)->assertUnprocessable()->assertJsonValidationErrors('class_id');
        $this->api($user, '?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->api($user, '?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->api($user, '?from=2026-12-31')->assertOk()->assertJsonPath('total_overdue', 0);
        $this->api($user, '?from=2026-12-31&to=2026-12-30')->assertUnprocessable()->assertJsonValidationErrors('to');
        $current->update(['is_current' => false]);
        $this->api($user)->assertUnprocessable()->assertJsonValidationErrors('academic_year_id');
    }

    public function test_mismatched_enrollment_class_year_fails_closed(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $other = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $other->id]);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $this->fee($enrollment);
        $this->api($this->user('accountant'))->assertStatus(503);
    }

    public function test_inconsistent_overdue_data_fails_closed_instead_of_hiding_a_line(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $this->fee($enrollment, ['amount_due' => 100, 'amount_paid' => 100]);
        $this->api($this->user('accountant'))->assertStatus(503);
    }
}
