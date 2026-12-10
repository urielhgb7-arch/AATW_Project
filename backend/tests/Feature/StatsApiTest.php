<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\StudentFeeStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class StatsApiTest extends TestCase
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
        CarbonImmutable::setTestNow('2027-01-02 12:00:00 UTC');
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

    private function api(string $route, ?User $user, string $query = '')
    {
        Auth::forgetGuards();
        $headers = $user === null ? [] : ['Authorization' => 'Bearer '.$user->createToken('stats-test')->plainTextToken];

        return $this->getJson('/api/v1/stats/'.$route.$query, $headers);
    }

    private function enrollment(AcademicYear $year, SchoolClass $class): Enrollment
    {
        return Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'confirmed']);
    }

    private function fee(Enrollment $enrollment, FeeType $type, int $due, int $paid, string $date, StudentFeeStatus $status): StudentFee
    {
        return StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id,
            'installment_rank' => null, 'amount_due' => $due, 'amount_paid' => $paid, 'due_date' => $date, 'status' => $status]);
    }

    private function payment(Enrollment $enrollment, string $method, int $amount, string $paidAt, array $allocations): Payment
    {
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'method' => $method,
            'amount' => $amount, 'status' => PaymentStatus::Succeeded, 'paid_at' => $paidAt]);
        foreach ($allocations as [$fee, $value]) {
            PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => $value]);
        }

        return $payment;
    }

    public function test_openapi_shapes_and_all_documented_common_filters(): void
    {
        $spec = Yaml::parseFile(base_path('../docs/openapi.yaml'));
        foreach (['overview', 'collection-by-class', 'payments-timeline', 'overdue'] as $route) {
            $get = $spec['paths']['/stats/'.$route]['get'];
            $this->assertSame(['admin', 'accountant'], $get['x-roles']);
            $params = array_map(fn ($p) => $p['name'] ?? basename($p['$ref']), $get['parameters']);
            foreach (['AcademicYearFilter', 'class_id', 'From', 'To'] as $required) {
                $this->assertContains($required, $params);
            }
        }
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = $this->enrollment($year, $class);
        $this->fee($enrollment, FeeType::factory()->create(), 100, 0, '2026-12-30', StudentFeeStatus::Overdue);
        $user = $this->user('admin');
        $overview = $this->api('overview', $user)->assertOk()->json();
        $documented = array_keys($spec['components']['schemas']['StatsOverview']['properties']);
        sort($documented);
        $actual = array_keys($overview);
        sort($actual);
        $this->assertSame($documented, $actual);
        $this->api('collection-by-class', $user)->assertOk()->assertJsonStructure(['data' => [['class_id', 'class_name', 'amount_due', 'amount_paid', 'collection_rate']]]);
        $this->api('payments-timeline', $user)->assertOk()->assertJsonStructure(['data']);
        $this->api('overdue', $user)->assertOk()->assertJsonStructure(['total_overdue', 'students_count', 'data' => [['enrollment_id', 'student_name', 'class_name', 'amount_overdue', 'oldest_due_date', 'days_late']], 'meta']);
    }

    public function test_authorization_matrix_for_every_route(): void
    {
        AcademicYear::factory()->create(['is_current' => true]);
        foreach (['overview', 'collection-by-class', 'payments-timeline', 'overdue'] as $route) {
            $this->api($route, null)->assertUnauthorized();
            foreach (['admin', 'accountant'] as $role) {
                $this->api($route, $this->user($role))->assertOk();
            }
            foreach (['secretary', 'guardian', null] as $role) {
                $user = $this->user($role);
                $user->givePermissionTo(Permission::findOrCreate('viewAny', 'web'));
                $this->api($route, $user)->assertForbidden();
            }
        }
    }

    public function test_exact_balances_filters_and_local_timeline_without_double_counting_allocations(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $classA = SchoolClass::factory()->create(['academic_year_id' => $year->id, 'name' => 'A']);
        $classB = SchoolClass::factory()->create(['academic_year_id' => $year->id, 'name' => 'B']);
        $enrollment = $this->enrollment($year, $classA);
        $other = $this->enrollment($year, $classB);
        $type = FeeType::factory()->create(['kind' => 'tuition']);
        $fee1 = $this->fee($enrollment, $type, 100, 70, '2026-12-30', StudentFeeStatus::Overdue);
        $fee2 = $this->fee($enrollment, $type, 200, 130, '2027-01-20', StudentFeeStatus::Partial);
        $this->fee($other, $type, 50, 0, '2027-01-20', StudentFeeStatus::Pending);
        $this->payment($enrollment, 'momo', 100, '2026-12-31 23:30:00', [[$fee1, 70], [$fee2, 30]]);
        $this->payment($enrollment, 'cash', 100, '2027-01-02 10:00:00', [[$fee2, 100]]);
        Payment::factory()->create(['enrollment_id' => $enrollment->id, 'status' => PaymentStatus::Pending, 'amount' => 999]);
        $user = $this->user('admin');

        $result = $this->api('overview', $user)->assertOk()->json();
        $this->assertSame(350, $result['amount_due']);
        $this->assertSame(200, $result['amount_paid']);
        $this->assertEqualsWithDelta(200 / 350, $result['collection_rate'], 0.0000001);
        $this->assertSame(30, $result['amount_overdue']);
        $this->assertSame(1, $result['students_overdue']);
        $this->assertSame(2, $result['enrolled_students']);
        $this->assertSame(['cash' => 100, 'momo' => 100], collect($result['by_method'])->sortKeys()->all());
        $this->assertSame(200, $result['by_fee_kind']['tuition']);
        $this->api('overview', $user, '?class_id='.$classA->id.'&from=2026-12-30&to=2026-12-30')->assertOk()
            ->assertJsonPath('amount_due', 100)->assertJsonPath('amount_paid', 70)->assertJsonPath('by_method.momo', 70);
        $this->api('collection-by-class', $user, '?class_id='.$classB->id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount_due', 50)->assertJsonPath('data.0.amount_paid', 0);
        $timeline = $this->api('payments-timeline', $user, '?granularity=day')->assertOk()->json('data');
        $this->assertSame('2027-01-01', $timeline[0]['period']);
        $this->assertSame(100, $timeline[0]['amount']);
        $this->assertSame(1, $timeline[0]['count']);
        $this->assertSame('2027-01-02', $timeline[1]['period']);
        $this->assertSame(100, $timeline[1]['amount']);
        $this->api('payments-timeline', $user, '?granularity=day&from=2027-01-01&to=2027-01-01')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount', 100);
        $this->api('payments-timeline', $user, '?granularity=hour')->assertUnprocessable()->assertJsonValidationErrors('granularity');
    }

    public function test_refunds_are_subtracted_once_and_negative_period_is_not_falsified(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = $this->enrollment($year, $class);
        $fee = $this->fee($enrollment, FeeType::factory()->create(), 100, 80, '2026-12-30', StudentFeeStatus::Overdue);
        $payment = $this->payment($enrollment, 'momo', 100, '2027-01-01 08:00:00', [[$fee, 100]]);
        Refund::factory()->create(['payment_id' => $payment->id, 'amount' => 20, 'status' => RefundStatus::Processed, 'processed_at' => '2027-01-02 08:00:00']);
        $user = $this->user('accountant');
        $this->api('overview', $user)->assertOk()->assertJsonPath('amount_paid', 80)
            ->assertJsonPath('refunds_processed', 20)->assertJsonPath('by_method.momo', 80);
        $this->api('payments-timeline', $user, '?granularity=week')->assertOk()->assertJsonPath('data.0.amount', 80);
        $this->api('payments-timeline', $user, '?granularity=day')->assertStatus(503);
        $fee->update(['amount_paid' => 0]);
        Refund::factory()->create(['payment_id' => $payment->id, 'amount' => 80, 'status' => RefundStatus::Processed, 'processed_at' => '2027-01-02 10:00:00']);
        $payment->update(['status' => PaymentStatus::Refunded]);
        $this->api('overview', $user)->assertOk()->assertJsonPath('amount_paid', 0)->assertJsonPath('refunds_processed', 100);
        $this->api('payments-timeline', $user, '?granularity=week')->assertOk()->assertJsonPath('data.0.amount', 0);
    }

    public function test_cancelled_enrollment_is_excluded_from_balances_but_retained_in_cash_history(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = $this->enrollment($year, $class);
        $fee = $this->fee($enrollment, FeeType::factory()->create(), 100, 100, '2026-12-30', StudentFeeStatus::Paid);
        $this->payment($enrollment, 'cash', 100, '2027-01-01 08:00:00', [[$fee, 100]]);
        $enrollment->update(['status' => 'cancelled']);
        $user = $this->user('admin');
        $this->api('overview', $user)->assertOk()->assertJsonPath('amount_due', 0)->assertJsonPath('amount_paid', 0);
        $this->api('payments-timeline', $user)->assertOk()->assertJsonPath('data.0.amount', 100);
        $enrollment->delete();
        $this->api('payments-timeline', $user)->assertOk()->assertJsonPath('data.0.amount', 100);
    }

    public function test_no_current_year_and_malformed_filters_are_rejected_for_all_routes(): void
    {
        $user = $this->user('admin');
        foreach (['overview', 'collection-by-class', 'payments-timeline', 'overdue'] as $route) {
            $this->api($route, $user)->assertUnprocessable()->assertJsonValidationErrors('academic_year_id');
        }
        AcademicYear::factory()->create(['is_current' => true]);
        foreach (['overview', 'collection-by-class', 'payments-timeline', 'overdue'] as $route) {
            $this->api($route, $user, '?from=2027-02-29')->assertUnprocessable()->assertJsonValidationErrors('from');
            $this->api($route, $user, '?from=2027-01-02&to=2027-01-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        }
    }

    public function test_invalid_allocations_and_swapped_fee_balances_are_not_hidden(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = $this->enrollment($year, $class);
        $type = FeeType::factory()->create();
        $one = $this->fee($enrollment, $type, 100, 30, '2026-12-30', StudentFeeStatus::Overdue);
        $two = $this->fee($enrollment, $type, 100, 70, '2027-01-20', StudentFeeStatus::Partial);
        $this->payment($enrollment, 'cash', 100, '2027-01-01 08:00:00', [[$one, 70], [$two, 30]]);
        $this->api('overview', $this->user('admin'))->assertStatus(503);
    }

    public function test_empty_reports_month_boundaries_and_to_only_filter(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $user = $this->user('accountant');
        $this->api('overview', $user)->assertOk()->assertJsonPath('amount_due', 0)->assertJsonPath('amount_paid', 0)
            ->assertJsonPath('students_overdue', 0);
        $this->api('payments-timeline', $user)->assertOk()->assertJsonCount(0, 'data');
        $enrollment = $this->enrollment($year, $class);
        $fee = $this->fee($enrollment, FeeType::factory()->create(), 100, 100, '2027-01-20', StudentFeeStatus::Paid);
        $this->payment($enrollment, 'cash', 100, '2026-12-31 23:30:00', [[$fee, 100]]);
        $this->api('payments-timeline', $user, '?granularity=month&to=2027-01-01')->assertOk()
            ->assertJsonPath('data.0.period', '2027-01-01')->assertJsonPath('data.0.amount', 100);
        $this->api('payments-timeline', $user, '?granularity=week')->assertOk()
            ->assertJsonPath('data.0.period', '2026-12-28');
    }

    public function test_a_successful_unallocated_payment_makes_the_report_unavailable(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = $this->enrollment($year, $class);
        Payment::factory()->create(['enrollment_id' => $enrollment->id, 'status' => PaymentStatus::Succeeded,
            'amount' => 50, 'paid_at' => '2027-01-01 10:00:00']);
        $user = $this->user('admin');
        $this->api('overview', $user)->assertStatus(503);
        $this->api('collection-by-class', $user)->assertStatus(503);
        $this->api('payments-timeline', $user)->assertStatus(503);
    }

    public function test_processed_refund_on_a_non_successful_payment_is_not_ignored(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = $this->enrollment($year, $class);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => 50, 'status' => PaymentStatus::Pending]);
        Refund::factory()->create(['payment_id' => $payment->id, 'amount' => 10, 'status' => RefundStatus::Processed,
            'processed_at' => '2027-01-02 08:00:00']);
        $user = $this->user('admin');
        $this->api('overview', $user)->assertStatus(503);
        $this->api('payments-timeline', $user)->assertStatus(503);
    }

    public function test_unallocated_refund_for_part_of_a_payment_is_not_guessed(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = $this->enrollment($year, $class);
        $type = FeeType::factory()->create();
        $one = $this->fee($enrollment, $type, 100, 40, '2026-12-30', StudentFeeStatus::Overdue);
        $two = $this->fee($enrollment, $type, 100, 50, '2027-01-20', StudentFeeStatus::Partial);
        $payment = $this->payment($enrollment, 'cash', 100, '2027-01-01 08:00:00', [[$one, 50], [$two, 50]]);
        Refund::factory()->create(['payment_id' => $payment->id, 'amount' => 10, 'status' => RefundStatus::Processed, 'processed_at' => '2027-01-02 08:00:00']);
        $user = $this->user('admin');
        $this->api('overview', $user)->assertOk()->assertJsonPath('amount_paid', 90);
        $this->api('overview', $user, '?to=2026-12-31')->assertStatus(503);
    }
}
