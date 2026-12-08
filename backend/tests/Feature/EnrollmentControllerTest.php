<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EnrollmentControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AcademicYear $year;

    private SchoolClass $class;

    private Student $student;

    private FeeType $tuition;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->year = AcademicYear::factory()->create();
        $this->class = SchoolClass::factory()->create([
            'academic_year_id' => $this->year->id,
            'level' => '6e',
        ]);
        $this->student = Student::factory()->create();

        $this->tuition = FeeType::factory()->create([
            'code' => 'SCOL',
            'kind' => 'tuition',
            'is_mandatory' => true,
        ]);

        FeeSchedule::factory()->create([
            'fee_type_id' => $this->tuition->id,
            'academic_year_id' => $this->year->id,
            'level' => '6e',
            'amount' => 150000,
        ]);

        foreach ([[1, '33.33'], [2, '33.33'], [3, '33.34']] as [$rank, $percentage]) {
            InstallmentPlan::factory()->create([
                'academic_year_id' => $this->year->id,
                'level' => '6e',
                'rank' => $rank,
                'percentage' => $percentage,
                'due_date' => '2026-10-0'.$rank,
            ]);
        }
    }

    public function test_post_enrollments_cree_une_inscription_en_attente(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/enrollments', [
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'class_id' => $this->class->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('student_id', $this->student->id);

        $this->assertDatabaseHas('enrollments', [
            'id' => $response->json('id'),
            'status' => 'pending',
        ]);
    }

    public function test_post_enrollments_confirm_cree_les_tranches_et_passe_confirme(): void
    {
        $enrollment = Enrollment::factory()->create([
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'class_id' => $this->class->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/enrollments/{$enrollment->id}/confirm");

        $response->assertOk()
            ->assertJsonPath('enrollment.status', 'confirmed');

        $enrollment->refresh();
        $this->assertSame('confirmed', $enrollment->status);

        $amounts = StudentFee::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('fee_type_id', $this->tuition->id)
            ->orderBy('installment_rank')
            ->pluck('amount_due')
            ->map(fn ($amount) => (int) $amount)
            ->all();

        $this->assertSame([49995, 49995, 50010], $amounts);
    }

    public function test_double_confirmation_ne_cree_pas_de_doublon(): void
    {
        $enrollment = Enrollment::factory()->create([
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'class_id' => $this->class->id,
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/enrollments/{$enrollment->id}/confirm")
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/enrollments/{$enrollment->id}/confirm")
            ->assertOk();

        $this->assertSame(3, StudentFee::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('fee_type_id', $this->tuition->id)
            ->whereNotNull('installment_rank')
            ->count());
    }

    public function test_confirmation_d_une_inscription_annulee_retourne_une_erreur(): void
    {
        $enrollment = Enrollment::factory()->create([
            'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id,
            'class_id' => $this->class->id,
            'status' => 'cancelled',
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/enrollments/{$enrollment->id}/confirm");

        $response->assertStatus(409);
        $this->assertSame('cancelled', $enrollment->fresh()->status);
        $this->assertSame(0, StudentFee::query()->where('enrollment_id', $enrollment->id)->count());
    }
}
