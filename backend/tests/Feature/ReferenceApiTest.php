<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Fees\InstallmentPlanService;
use App\Services\References\AcademicYearService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

class ReferenceApiTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }

    private string $adminToken;

    use UsesReferenceTestDatabase;

    public function refreshDatabase(): void
    {
        $this->assertReferenceTestConnection();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RoleSeeder::class);
        $this->adminToken = $this->tokenFor('admin');
    }

    private function tokenFor(?string $role, ?string $legacyRole = null): string
    {
        $user = User::factory()->create(['role' => $legacyRole]);
        if ($role !== null) {
            $user->assignRole($role);
        }

        return $user->createToken('test')->plainTextToken;
    }

    private function api(string $method, string $uri, array $data = [], ?string $token = null)
    {
        // Request guards cache their user in-process; reset between simulated requests.
        Auth::forgetGuards();
        $headers = $token === '' ? [] : ['Authorization' => 'Bearer '.($token ?? $this->adminToken)];

        return $this->json($method, '/api/v1/'.$uri, $data, $headers);
    }

    private function yearInput(string $label, bool $current = false): array
    {
        return ['label' => $label, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30', 'is_current' => $current];
    }

    public function test_authentication_and_full_role_matrix_enforce_spatie_roles(): void
    {
        $year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $type = FeeType::factory()->create();
        $schedule = FeeSchedule::factory()->create(['fee_type_id' => $type->id, 'academic_year_id' => $year->id]);
        $plan = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'percentage' => '100.00']);

        $reads = [
            'academic-years', 'academic-years/'.$year->id,
            'classes', 'classes/'.$class->id,
            'fee-types', 'fee-schedules', 'installment-plans',
        ];
        $writes = [
            ['POST', 'academic-years'], ['PUT', 'academic-years/'.$year->id], ['DELETE', 'academic-years/'.$year->id],
            ['POST', 'classes'], ['PUT', 'classes/'.$class->id], ['DELETE', 'classes/'.$class->id],
            ['POST', 'fee-types'], ['PUT', 'fee-types/'.$type->id], ['DELETE', 'fee-types/'.$type->id],
            ['POST', 'fee-schedules'], ['PUT', 'fee-schedules/'.$schedule->id], ['DELETE', 'fee-schedules/'.$schedule->id],
            ['POST', 'installment-plans'], ['DELETE', 'installment-plans/'.$plan->id],
        ];

        foreach ($reads as $uri) {
            $this->api('GET', $uri, token: '')->assertUnauthorized();
            $this->api('GET', $uri, token: 'invalid')->assertUnauthorized();
            $this->api('GET', $uri)->assertOk();
        }
        foreach ($writes as [$method, $uri]) {
            $this->api($method, $uri, token: '')->assertUnauthorized();
        }

        foreach (['accountant', 'secretary'] as $role) {
            $token = $this->tokenFor($role);
            foreach ($reads as $uri) {
                $this->api('GET', $uri, token: $token)->assertOk();
            }
            $this->api('HEAD', 'academic-years', token: $token)->assertOk();
            foreach ($writes as [$method, $uri]) {
                $this->api($method, $uri, token: $token)->assertForbidden();
            }
        }

        // A legacy users.role=admin is not a second authorization system.
        foreach ([$this->tokenFor('guardian', 'admin'), $this->tokenFor(null, 'admin')] as $token) {
            foreach ($reads as $uri) {
                $this->api('GET', $uri, token: $token)->assertForbidden();
            }
            foreach ($writes as [$method, $uri]) {
                $this->api($method, $uri, token: $token)->assertForbidden();
            }
        }

        Auth::forgetGuards();
        $this->get('/api/v1/academic-years')->assertUnauthorized()->assertHeader('content-type', 'application/json');
    }

    public function test_generic_spatie_permissions_do_not_bypass_the_role_matrix(): void
    {
        $user = User::factory()->create(['role' => 'guardian']);
        $user->assignRole('guardian');
        foreach (['viewAny', 'view', 'create', 'update', 'delete'] as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            $user->givePermissionTo($permission);
        }
        $token = $user->createToken('test')->plainTextToken;
        $year = AcademicYear::factory()->create();

        $this->api('GET', 'academic-years', token: $token)->assertForbidden();
        $this->api('GET', 'academic-years/'.$year->id, token: $token)->assertForbidden();
        $this->api('POST', 'academic-years', $this->yearInput('esc'), $token)->assertForbidden();
        $this->api('PUT', 'academic-years/'.$year->id, $this->yearInput('esc'), $token)->assertForbidden();
        $this->api('DELETE', 'academic-years/'.$year->id, token: $token)->assertForbidden();
    }

    public function test_only_agreed_routes_are_exposed_and_missing_records_are_404(): void
    {
        foreach (['academic-years/999999999', 'classes/999999999'] as $uri) {
            $this->api('GET', $uri)->assertNotFound();
        }
        foreach (['fee-types/1', 'fee-schedules/1', 'installment-plans/1'] as $uri) {
            $this->api('GET', $uri)->assertStatus(405);
        }
        $this->api('PATCH', 'academic-years/1', $this->yearInput('x'))->assertStatus(405);
        $expected = [
            'GET api/v1/academic-years', 'POST api/v1/academic-years',
            'GET api/v1/academic-years/{academicYear}', 'PUT api/v1/academic-years/{academicYear}', 'DELETE api/v1/academic-years/{academicYear}',
            'GET api/v1/classes', 'POST api/v1/classes',
            'GET api/v1/classes/{schoolClass}', 'PUT api/v1/classes/{schoolClass}', 'DELETE api/v1/classes/{schoolClass}',
            'GET api/v1/fee-types', 'POST api/v1/fee-types', 'PUT api/v1/fee-types/{feeType}', 'DELETE api/v1/fee-types/{feeType}',
            'GET api/v1/fee-schedules', 'POST api/v1/fee-schedules', 'PUT api/v1/fee-schedules/{feeSchedule}', 'DELETE api/v1/fee-schedules/{feeSchedule}',
            'GET api/v1/installment-plans', 'POST api/v1/installment-plans', 'DELETE api/v1/installment-plans/{installmentPlan}',
        ];
        $actual = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match('~^api/v1/(academic-years|classes|fee-types|fee-schedules|installment-plans)(/|$)~', $route->uri())) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $actual[] = $method.' '.$route->uri();
                }
            }
            $this->assertStringNotContainsString('api/v1/v1/', $route->uri());
        }
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
        $this->getJson('/api/v1/ping')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_real_routes_reject_wrong_guard_roles_and_keep_json_errors(): void
    {
        $year = AcademicYear::factory()->create();
        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole('guardian');
        $wrongGuard = Role::create(['name' => 'admin', 'guard_name' => 'api']);
        DB::table('model_has_roles')->insert(['role_id' => $wrongGuard->id, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
        $token = $user->createToken('wrong-guard')->plainTextToken;
        $this->api('GET', 'academic-years/'.$year->id, token: $token)->assertForbidden()->assertJsonStructure(['message']);
        $this->api('POST', 'academic-years', $this->yearInput('Non autorisé'), $token)->assertForbidden();
        $this->api('GET', 'academic-years/999999999', token: '')->assertUnauthorized();
        $this->api('GET', 'academic-years/999999999', token: $token)->assertForbidden();
        $this->api('GET', 'academic-years/not-a-number')->assertNotFound()->assertJsonStructure(['message']);
        $this->api('GET', 'classes/9999999999999999999999999999999999999999')->assertNotFound()->assertJsonStructure(['message']);
        $this->api('POST', 'academic-years', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
    }

    public function test_every_reference_list_has_stable_page_metadata_and_the_three_filters_work(): void
    {
        $firstYear = AcademicYear::factory()->create();
        $secondYear = AcademicYear::factory()->create();
        $firstType = FeeType::factory()->create();
        $secondType = FeeType::factory()->create();
        SchoolClass::factory()->create(['academic_year_id' => $firstYear->id, 'level' => '6e']);
        SchoolClass::factory()->create(['academic_year_id' => $secondYear->id, 'level' => '5e']);
        FeeSchedule::factory()->create(['academic_year_id' => $firstYear->id, 'fee_type_id' => $firstType->id, 'level' => '6e']);
        FeeSchedule::factory()->create(['academic_year_id' => $secondYear->id, 'fee_type_id' => $secondType->id, 'level' => '5e']);
        InstallmentPlan::factory()->create(['academic_year_id' => $firstYear->id, 'level' => '6e', 'rank' => 1, 'percentage' => 50]);
        InstallmentPlan::factory()->create(['academic_year_id' => $firstYear->id, 'level' => '6e', 'rank' => 2, 'percentage' => 50]);
        InstallmentPlan::factory()->create(['academic_year_id' => $secondYear->id, 'level' => '5e', 'rank' => 1, 'percentage' => 100]);

        foreach (['academic-years', 'classes', 'fee-types', 'fee-schedules', 'installment-plans'] as $path) {
            $this->api('GET', $path)->assertOk()->assertJsonPath('meta.per_page', 20)->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total', 'last_page'], 'links']);
            $this->api('GET', $path.'?per_page=1&page=2')->assertOk()->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.current_page', 2)->assertJsonCount(1, 'data');
            $this->api('GET', $path.'?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
            $this->api('GET', $path.'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        }
        foreach (['classes' => 1, 'fee-schedules' => 1, 'installment-plans' => 2] as $path => $count) {
            $this->api('GET', $path.'?academic_year_id='.$firstYear->id.'&level=6e')->assertOk()->assertJsonPath('meta.total', $count)->assertJsonCount($count, 'data');
            $this->api('GET', $path.'?academic_year_id='.$secondYear->id.'&level=6e')->assertOk()->assertJsonCount(0, 'data');
        }
        $this->api('GET', 'installment-plans?academic_year_id='.$firstYear->id.'&level=6e&per_page=1&page=2')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.rank', 2);
    }

    public function test_academic_year_crud_and_current_year_switch(): void
    {
        $first = $this->api('POST', 'academic-years', $this->yearInput('2026-2027'))
            ->assertCreated()->assertJsonPath('label', '2026-2027')->assertJsonPath('is_current', false)->json();
        $this->assertArrayNotHasKey('data', $first);
        $this->assertIsInt($first['id']);
        $this->assertSame('2026-09-01', $first['start_date']);

        $second = $this->api('POST', 'academic-years', $this->yearInput('2027-2028', true))
            ->assertCreated()->assertJsonPath('is_current', true)->json();
        $this->api('PUT', 'academic-years/'.$first['id'], $this->yearInput('2026-2027', true))
            ->assertOk()->assertJsonPath('is_current', true);
        $this->assertFalse(AcademicYear::findOrFail($second['id'])->is_current);
        $this->assertSame(1, AcademicYear::query()->where('is_current', true)->count());

        $this->api('PUT', 'academic-years/'.$first['id'], $this->yearInput('2026-2027', false))->assertOk();
        $this->assertSame(0, AcademicYear::query()->where('is_current', true)->count());
        $this->api('POST', 'academic-years', $this->yearInput('2026-2027'))->assertUnprocessable()->assertJsonValidationErrors('label');
        $this->api('POST', 'academic-years', ['label' => 'Bad', 'start_date' => '2026-12-01', 'end_date' => '2026-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->api('POST', 'academic-years', ['label' => 'Year zero', 'start_date' => '0000-01-01', 'end_date' => '0001-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $bad = $this->yearInput('wrong type');
        $bad['is_current'] = 'true';
        $this->api('POST', 'academic-years', $bad)->assertUnprocessable()->assertJsonValidationErrors('is_current');
        $this->api('GET', 'academic-years/'.$first['id'])->assertOk()->assertJsonPath('id', $first['id']);
        $this->api('DELETE', 'academic-years/'.$second['id'])->assertNoContent();
    }

    public function test_failed_current_year_write_rolls_back_the_previous_current_year(): void
    {
        $current = AcademicYear::factory()->create(['label' => 'Unique label', 'is_current' => true]);

        try {
            app(AcademicYearService::class)->create($this->yearInput('Unique label', true));
            $this->fail('A duplicate label must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('label', $exception->errors());
            $this->assertTrue($current->refresh()->is_current);
            $this->assertSame(1, AcademicYear::query()->where('is_current', true)->count());
        }
    }

    public function test_classes_validate_filter_count_and_preserve_existing_classification(): void
    {
        $year = AcademicYear::factory()->create();
        $otherYear = AcademicYear::factory()->create();
        $input = ['academic_year_id' => $year->id, 'name' => '6e A', 'level' => '6e', 'capacity' => 40];
        $class = $this->api('POST', 'classes', $input)->assertCreated()->assertJsonPath('enrolled_count', 0)->json();
        $this->assertSame(40, $class['capacity']);
        $this->api('GET', 'classes/'.$class['id'])->assertOk()->assertJsonPath('name', '6e A');

        SchoolClass::factory()->create(['academic_year_id' => $otherYear->id, 'name' => '5e A', 'level' => '5e']);
        Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class['id']]);
        Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class['id'], 'status' => 'cancelled']);
        $deleted = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class['id']]);
        $deleted->delete();

        $this->api('GET', 'classes?academic_year_id='.$year->id.'&level=6e&per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.enrolled_count', 2)
            ->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.total', 1);
        $this->api('GET', 'classes?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->api('PUT', 'classes/'.$class['id'], array_replace($input, ['name' => '6e B']))->assertOk()->assertJsonPath('name', '6e B');
        $this->api('PUT', 'classes/'.$class['id'], array_replace($input, ['academic_year_id' => $otherYear->id]))->assertStatus(409);
        $this->api('PUT', 'classes/'.$class['id'], array_replace($input, ['level' => '5e']))->assertStatus(409);
        $this->api('DELETE', 'classes/'.$class['id'], ['confirm' => true])->assertStatus(409);
        $this->api('POST', 'classes', array_replace($input, ['capacity' => 0]))->assertUnprocessable()->assertJsonValidationErrors('capacity');
        $this->api('POST', 'classes', array_replace($input, ['capacity' => '40']))->assertUnprocessable()->assertJsonValidationErrors('capacity');
        $this->api('POST', 'classes', array_replace($input, ['academic_year_id' => 99999999]))->assertUnprocessable()->assertJsonValidationErrors('academic_year_id');

        $free = $this->api('POST', 'classes', ['academic_year_id' => $year->id, 'name' => '6e C', 'level' => '6e'])->assertCreated()->json();
        $this->assertArrayNotHasKey('capacity', $free);
        $this->api('DELETE', 'classes/'.$free['id'])->assertNoContent();
    }

    public function test_year_and_type_deletion_protect_soft_deleted_enrollments_and_financial_history(): void
    {
        $year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $feeType = FeeType::factory()->create();
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $feeType->id, 'amount_due' => 75000, 'amount_paid' => 25000]);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => 25000, 'status' => PaymentStatus::Succeeded]);
        $allocation = PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => 25000]);
        $enrollment->delete();

        $this->api('DELETE', 'academic-years/'.$year->id, ['confirm' => true])->assertStatus(409);
        $this->api('DELETE', 'classes/'.$class->id, ['confirm' => true])->assertStatus(409);
        $this->api('DELETE', 'fee-types/'.$feeType->id, ['confirm' => true])->assertStatus(409);
        $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseHas('student_fees', ['id' => $fee->id, 'amount_due' => 75000, 'amount_paid' => 25000]);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'amount' => 25000]);
        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->id, 'amount' => 25000]);

        // Even an inconsistent historic enrollment pointing to a class from another year is protected.
        $otherYear = AcademicYear::factory()->create();
        $otherClass = SchoolClass::factory()->create(['academic_year_id' => $otherYear->id]);
        Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $otherClass->id])->delete();
        $this->api('DELETE', 'academic-years/'.$otherYear->id)->assertStatus(409);

        $freeType = FeeType::factory()->create();
        $this->api('DELETE', 'fee-types/'.$freeType->id)->assertNoContent();
    }

    public function test_deletions_refuse_to_cascade_through_configuration_even_without_enrollments(): void
    {
        $yearWithClass = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $yearWithClass->id]);
        $yearWithSchedule = AcademicYear::factory()->create();
        $type = FeeType::factory()->create();
        $schedule = FeeSchedule::factory()->create(['academic_year_id' => $yearWithSchedule->id, 'fee_type_id' => $type->id]);
        $yearWithPlan = AcademicYear::factory()->create();
        $plan = InstallmentPlan::factory()->create(['academic_year_id' => $yearWithPlan->id, 'percentage' => '100']);

        $this->api('DELETE', 'academic-years/'.$yearWithClass->id)->assertStatus(409)->assertJsonStructure(['message']);
        $this->api('DELETE', 'academic-years/'.$yearWithSchedule->id)->assertStatus(409);
        $this->api('DELETE', 'academic-years/'.$yearWithPlan->id)->assertStatus(409);
        $this->api('DELETE', 'fee-types/'.$type->id)->assertStatus(409);
        $this->assertDatabaseHas('classes', ['id' => $class->id]);
        $this->assertDatabaseHas('fee_schedules', ['id' => $schedule->id]);
        $this->assertDatabaseHas('installment_plans', ['id' => $plan->id]);

        $this->api('DELETE', 'classes/'.$class->id)->assertNoContent();
        $this->api('DELETE', 'academic-years/'.$yearWithClass->id)->assertNoContent();
        $this->api('DELETE', 'fee-schedules/'.$schedule->id)->assertNoContent();
        $this->api('DELETE', 'fee-types/'.$type->id)->assertNoContent();
        $this->api('DELETE', 'academic-years/'.$yearWithSchedule->id)->assertNoContent();
        $this->api('DELETE', 'installment-plans/'.$plan->id)->assertNoContent();
        $this->api('DELETE', 'academic-years/'.$yearWithPlan->id)->assertNoContent();
    }

    public function test_fee_types_and_schedules_keep_confirmed_fees_and_payments_unchanged(): void
    {
        $year = AcademicYear::factory()->create();
        $typeInput = ['code' => 'SCOLARITE', 'label' => 'Scolarite', 'kind' => 'tuition', 'is_mandatory' => true];
        $type = $this->api('POST', 'fee-types', $typeInput)->assertCreated()->json();
        $this->assertIsBool($type['is_mandatory']);
        $this->api('POST', 'fee-types', $typeInput)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->api('POST', 'fee-types', array_replace($typeInput, ['code' => 'X', 'kind' => 'unknown']))->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->api('PUT', 'fee-types/'.$type['id'], array_replace($typeInput, ['label' => 'Scolarite annuelle']))->assertOk();

        $input = ['fee_type_id' => $type['id'], 'academic_year_id' => $year->id, 'level' => '6e', 'amount' => 75000];
        $schedule = $this->api('POST', 'fee-schedules', $input)->assertCreated()
            ->assertJsonPath('amount', 75000)->assertJsonPath('fee_type.code', 'SCOLARITE')->json();
        $this->assertArrayNotHasKey('data', $schedule);
        $this->api('POST', 'fee-schedules', $input)->assertUnprocessable()->assertJsonValidationErrors('fee_type_id');
        $free = $this->api('POST', 'fee-schedules', array_replace($input, ['level' => 'gratuit', 'amount' => 0]))
            ->assertCreated()->assertJsonPath('amount', 0)->json();
        $maximum = $this->api('POST', 'fee-schedules', array_replace($input, ['level' => 'maximum', 'amount' => 2147483647]))
            ->assertCreated()->assertJsonPath('amount', 2147483647)->json();
        $this->api('DELETE', 'fee-schedules/'.$free['id'])->assertNoContent();
        $this->api('DELETE', 'fee-schedules/'.$maximum['id'])->assertNoContent();
        foreach ([-1, 1.5, '75000', 2147483648] as $amount) {
            $this->api('POST', 'fee-schedules', array_replace($input, ['level' => '5e', 'amount' => $amount]))
                ->assertUnprocessable()->assertJsonValidationErrors('amount');
        }
        $this->api('POST', 'fee-schedules', array_replace($input, ['academic_year_id' => [], 'level' => []]))->assertUnprocessable();

        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id, 'level' => '6e']);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'confirmed']);
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type['id'], 'amount_due' => 75000, 'amount_paid' => 25000, 'status' => StudentFeeStatus::Partial]);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => 25000, 'status' => PaymentStatus::Succeeded]);
        $allocation = PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => 25000]);

        $this->api('PUT', 'fee-schedules/'.$schedule['id'], array_replace($input, ['amount' => 99000]))
            ->assertOk()->assertJsonPath('amount', 99000)->assertJsonPath('fee_type.id', $type['id']);
        $this->api('GET', 'fee-schedules?academic_year_id='.$year->id.'&level=6e')->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'fee-schedules?academic_year_id='.$year->id.'&level=5e')->assertOk()->assertJsonCount(0, 'data');
        $this->api('DELETE', 'fee-schedules/'.$schedule['id'])->assertNoContent();
        $this->assertDatabaseHas('student_fees', ['id' => $fee->id, 'amount_due' => 75000, 'amount_paid' => 25000]);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'amount' => 25000]);
        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->id, 'amount' => 25000]);
    }

    public function test_plan_precision_replacement_filters_and_deletions(): void
    {
        $year = AcademicYear::factory()->create();
        $otherYear = AcademicYear::factory()->create();
        InstallmentPlan::factory()->create(['academic_year_id' => $otherYear->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100.00']);
        InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '5e', 'rank' => 1, 'percentage' => '100.00']);
        InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100.00']);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id, 'level' => '6e']);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'confirmed']);
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'amount_due' => 75000, 'amount_paid' => 25000]);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => 25000, 'status' => PaymentStatus::Succeeded]);
        $allocation = PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => 25000]);

        // Preserve the lexical form 33.330 over HTTP: its numerical value is 33.33.
        $body = '{"academic_year_id":'.$year->id.',"level":"6e","installments":['
            .'{"rank":1,"percentage":33.330,"due_date":"2026-10-15"},'
            .'{"rank":2,"percentage":33.33,"due_date":"2027-01-15"},'
            .'{"rank":3,"percentage":33.34,"due_date":"2027-04-15"}]}';
        Auth::forgetGuards();
        $response = $this->call('POST', '/api/v1/installment-plans', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->adminToken,
        ], $body)->assertCreated()->assertJsonCount(3, 'data');
        $this->assertSame(33.33, $response->json('data.0.percentage'));
        $this->assertSame('2026-10-15', $response->json('data.0.due_date'));
        $this->api('GET', 'installment-plans?academic_year_id='.$year->id.'&level=6e')
            ->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.2.percentage', 33.34);
        $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $otherYear->id)->count());
        $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $year->id)->where('level', '5e')->count());
        $this->assertDatabaseHas('student_fees', ['id' => $fee->id, 'amount_due' => 75000, 'amount_paid' => 25000]);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'amount' => 25000]);
        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->id, 'amount' => 25000]);

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->api('DELETE', 'installment-plans/'.$ids[0])->assertStatus(409);
        $only = InstallmentPlan::query()->where('academic_year_id', $year->id)->where('level', '5e')->firstOrFail();
        $this->api('DELETE', 'installment-plans/'.$only->id)->assertNoContent();
        $this->assertDatabaseMissing('installment_plans', ['id' => $only->id]);
        $this->assertSame(3, InstallmentPlan::query()->whereIn('id', $ids)->count());
    }

    public function test_invalid_plan_input_never_changes_the_existing_plan(): void
    {
        $year = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100.00']);
        $item = ['rank' => 1, 'percentage' => 100, 'due_date' => '2026-10-15'];
        $base = ['academic_year_id' => $year->id, 'level' => '6e', 'installments' => [$item]];
        $invalid = [
            [],
            [array_replace($item, ['percentage' => 99.99])],
            [array_replace($item, ['percentage' => 0])],
            [array_replace($item, ['percentage' => 100.01])],
            [array_replace($item, ['percentage' => -1])],
            [array_replace($item, ['percentage' => '100'])],
            [array_replace($item, ['percentage' => true])],
            [array_replace($item, ['percentage' => 33.331])],
            [array_replace($item, ['percentage' => 0.001])],
            [array_replace($item, ['rank' => 0])],
            [array_replace($item, ['rank' => '1'])],
            [array_replace($item, ['due_date' => '2026-02-30'])],
            [array_replace($item, ['percentage' => 50]), array_replace($item, ['percentage' => 50])],
        ];
        foreach ($invalid as $items) {
            $this->api('POST', 'installment-plans', array_replace($base, ['installments' => $items]))->assertUnprocessable();
            $this->assertDatabaseHas('installment_plans', ['id' => $old->id, 'percentage' => '100.00']);
            $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $year->id)->where('level', '6e')->count());
        }
        $this->api('POST', 'installment-plans', array_replace($base, ['installments' => ['named' => $item]]))->assertUnprocessable();
    }

    public function test_service_rejects_invalid_installments_even_without_an_http_request(): void
    {
        $year = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100.00']);

        try {
            app(InstallmentPlanService::class)->replace($year->id, '6e', [
                ['rank' => 1, 'percentage' => 100, 'due_date' => 'not a date'],
            ]);
            $this->fail('Invalid dates must be rejected at the service boundary.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('installments.0.due_date', $exception->errors());
            $this->assertDatabaseHas('installment_plans', ['id' => $old->id, 'percentage' => '100.00']);
        }
    }

    public function test_transaction_rolls_back_the_old_plan_if_an_insert_fails_mid_replacement(): void
    {
        $year = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $year->id, 'level' => '6e', 'rank' => 1, 'percentage' => '100.00']);

        $insertCount = 0;
        InstallmentPlan::creating(function () use (&$insertCount): void {
            if (++$insertCount === 2) {
                throw new \RuntimeException('Simulated failure after the first insert.');
            }
        });

        try {
            app(InstallmentPlanService::class)->replace($year->id, '6e', [
                ['rank' => 1, 'percentage' => 50, 'due_date' => '2026-10-15'],
                ['rank' => 2, 'percentage' => 50, 'due_date' => '2027-01-15'],
            ]);
            $this->fail('The second insert should fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated failure after the first insert.', $exception->getMessage());
            $this->assertSame(2, $insertCount);
            $this->assertDatabaseHas('installment_plans', ['id' => $old->id, 'percentage' => '100.00']);
            $this->assertSame(1, InstallmentPlan::query()->where('academic_year_id', $year->id)->where('level', '6e')->count());
        } finally {
            InstallmentPlan::flushEventListeners();
        }
    }
}
