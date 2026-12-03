<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Fees\GeneralFeeService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

class ReferenceGeneralFeesIntegrationTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }
    use UsesReferenceTestDatabase;

    private string $adminToken;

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
        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole('admin');
        $this->adminToken = $user->createToken('test')->plainTextToken;
    }

    private function fixture(): array
    {
        $year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id, 'level' => '6e']);
        $enrollment = Enrollment::factory()->create([
            'academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'pending',
        ]);
        $type = FeeType::factory()->create([
            'code' => 'CANTINE', 'label' => 'Cantine', 'kind' => 'general', 'is_mandatory' => false,
        ]);
        $schedule = FeeSchedule::factory()->create([
            'academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '6e', 'amount' => 45000,
        ]);
        app(GeneralFeeService::class)->selectOptionalFees($enrollment, [$type->id]);

        return [$year, $enrollment, $type, $schedule];
    }

    private function api(string $method, string $uri, array $body = [])
    {
        Auth::forgetGuards();

        return $this->json($method, '/api/v1/'.$uri, $body, ['Authorization' => 'Bearer '.$this->adminToken]);
    }

    private function assertGenerationConflict(Enrollment $enrollment): void
    {
        try {
            app(GeneralFeeService::class)->generateGeneralFeeLines($enrollment);
            $this->fail('Un choix facultatif non facture et indisponible doit arreter la generation.');
        } catch (ConflictHttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
            $this->assertStringContainsString('frais facultatif choisi', $exception->getMessage());
        }
    }

    public function test_deleted_schedule_does_not_silently_omit_a_choice_or_partially_bill(): void
    {
        [$year, $enrollment, $type, $schedule] = $this->fixture();
        $mandatory = FeeType::factory()->create(['kind' => 'general', 'is_mandatory' => true]);
        FeeSchedule::factory()->create([
            'academic_year_id' => $year->id, 'fee_type_id' => $mandatory->id, 'level' => '6e', 'amount' => 5000,
        ]);

        $this->api('DELETE', 'fee-schedules/'.$schedule->id)->assertNoContent();
        $this->assertDatabaseHas('enrollment_optional_fees', ['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id]);
        $this->api('DELETE', 'fee-types/'.$type->id)->assertStatus(409);
        $this->assertGenerationConflict($enrollment);
        $this->assertSame(0, StudentFee::query()->where('enrollment_id', $enrollment->id)->count());

        $this->api('POST', 'fee-schedules', [
            'academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '6e', 'amount' => 45000,
        ])->assertCreated();
        $generated = app(GeneralFeeService::class)->generateGeneralFeeLines($enrollment);
        $this->assertCount(2, $generated);
        $this->assertDatabaseHas('student_fees', ['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id, 'amount_due' => 45000]);
        $this->assertDatabaseHas('student_fees', ['enrollment_id' => $enrollment->id, 'fee_type_id' => $mandatory->id, 'amount_due' => 5000]);
        $this->assertCount(0, app(GeneralFeeService::class)->generateGeneralFeeLines($enrollment));
    }

    public function test_retargeting_schedule_refuses_generation_until_selection_is_corrected(): void
    {
        [$year, $enrollment, $type, $schedule] = $this->fixture();
        $this->api('PUT', 'fee-schedules/'.$schedule->id, [
            'academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '5e', 'amount' => 45000,
        ])->assertOk();
        $this->assertGenerationConflict($enrollment);
        $this->assertSame(0, StudentFee::query()->where('enrollment_id', $enrollment->id)->count());
        app(GeneralFeeService::class)->selectOptionalFees($enrollment, []);
        $this->assertCount(0, app(GeneralFeeService::class)->generateGeneralFeeLines($enrollment));
    }

    public function test_reclassifying_type_refuses_generation_for_an_unbilled_choice(): void
    {
        [, $enrollment, $type] = $this->fixture();
        $this->api('PUT', 'fee-types/'.$type->id, [
            'code' => 'CANTINE', 'label' => 'Cantine', 'kind' => 'tuition', 'is_mandatory' => false,
        ])->assertOk();
        $this->assertGenerationConflict($enrollment);
        $this->assertSame(0, StudentFee::query()->where('enrollment_id', $enrollment->id)->count());
    }

    public function test_after_billing_schedule_changes_do_not_rewrite_line_and_kind_change_is_rejected(): void
    {
        [$year, $enrollment, $type, $schedule] = $this->fixture();
        $first = app(GeneralFeeService::class)->generateGeneralFeeLines($enrollment);
        $this->assertCount(1, $first);
        $line = $first->first();
        $this->api('PUT', 'fee-schedules/'.$schedule->id, [
            'academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '6e', 'amount' => 99000,
        ])->assertOk()->assertJsonPath('amount', 99000);
        $this->api('DELETE', 'fee-schedules/'.$schedule->id)->assertNoContent();
        $this->api('PUT', 'fee-types/'.$type->id, [
            'code' => 'CANTINE', 'label' => 'Cantine', 'kind' => 'tuition', 'is_mandatory' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->assertSame('general', $type->fresh()->kind);
        $this->assertCount(0, app(GeneralFeeService::class)->generateGeneralFeeLines($enrollment));
        $this->assertDatabaseHas('student_fees', ['id' => $line->id, 'amount_due' => 45000]);
        $this->assertSame(1, StudentFee::query()->where('enrollment_id', $enrollment->id)->count());
    }

    public function test_unbilled_pending_choice_uses_the_current_schedule_amount(): void
    {
        [$year, $enrollment, $type, $schedule] = $this->fixture();
        $this->api('PUT', 'fee-schedules/'.$schedule->id, [
            'academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '6e', 'amount' => 99000,
        ])->assertOk();
        $lines = app(GeneralFeeService::class)->generateGeneralFeeLines($enrollment);
        $this->assertCount(1, $lines);
        $this->assertSame(99000, $lines->first()->amount_due);
    }
}
