<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class StudentUs13Test extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshLaravelDatabase; }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function role(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function headers(?User $user): array
    {
        Auth::forgetGuards();

        return $user ? ['Authorization' => 'Bearer '.$user->createToken('us13')->plainTextToken] : [];
    }

    private function input(array $extra = []): array
    {
        return array_merge(['first_name' => 'Alice', 'last_name' => 'Soleil', 'birth_date' => '2015-02-03', 'gender' => 'F'], $extra);
    }

    public function test_creation_validation_roles_and_unique_matricule(): void
    {
        $this->postJson('/api/v1/students', $this->input())->assertUnauthorized();
        $accountant = $this->role('accountant');
        $this->postJson('/api/v1/students', [], $this->headers($accountant))->assertForbidden();
        $secretary = $this->role('secretary');
        $first = $this->postJson('/api/v1/students', $this->input(['matricule' => 'USR-13']), $this->headers($secretary))->assertCreated();
        $first->assertJsonPath('matricule', 'USR-13')->assertJsonPath('status', 'active')->assertJsonPath('current_class', null);
        $this->postJson('/api/v1/students', $this->input(['matricule' => 'USR-13']), $this->headers($secretary))->assertUnprocessable()->assertJsonValidationErrors('matricule');
        $this->postJson('/api/v1/students', $this->input(['gender' => 'X']), $this->headers($secretary))->assertUnprocessable()->assertJsonValidationErrors('gender');
        $this->postJson('/api/v1/students', $this->input(), $this->headers($secretary))->assertCreated()->assertJsonPath('status', 'active');
        $id = $first->json('id');
        $this->putJson('/api/v1/students/'.$id, $this->input(['last_name' => 'Lune']), $this->headers($secretary))->assertOk()->assertJsonPath('matricule', 'USR-13');
        $this->getJson('/api/v1/students/99999999999999999999999999999', $this->headers($secretary))->assertNotFound();
    }

    public function test_parent_scope_is_applied_before_search_and_pagination(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id, 'name' => 'Sixième']);
        $alice = Student::factory()->create(['first_name' => 'Alice', 'last_name' => 'Soleil', 'matricule' => 'A%1']);
        $bob = Student::factory()->create(['first_name' => 'Bob', 'last_name' => 'Lune', 'matricule' => 'B_2']);
        Enrollment::factory()->create(['student_id' => $alice->id, 'academic_year_id' => $year->id, 'class_id' => $class->id]);
        $user = $this->role('guardian');
        Guardian::factory()->create(['user_id' => $user->id])->students()->attach($alice->id);
        Guardian::factory()->create()->students()->attach($bob->id);
        $this->getJson('/api/v1/students?per_page=1', $this->headers($user))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $alice->id)->assertJsonPath('data.0.current_class', 'Sixième');
        $this->getJson('/api/v1/students?q=Bob', $this->headers($user))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/students?q=%25', $this->headers($user))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/students?q=_', $this->headers($user))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/students/'.$bob->id, $this->headers($user))->assertForbidden();
        $this->getJson('/api/v1/students?class_id='.$class->id, $this->headers($user))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/students', $this->headers($this->role('guardian')))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_archive_preserves_enrollment_history_and_requires_admin(): void
    {
        $student = Student::factory()->create();
        $secretary = $this->role('secretary');
        $admin = $this->role('admin');
        $this->deleteJson('/api/v1/students/'.$student->id, [], $this->headers($secretary))->assertForbidden();
        Enrollment::factory()->create(['student_id' => $student->id]);
        $this->deleteJson('/api/v1/students/'.$student->id, [], $this->headers($admin))->assertStatus(409);
        $this->assertDatabaseHas('students', ['id' => $student->id, 'deleted_at' => null]);
        $noHistory = Student::factory()->create();
        $this->deleteJson('/api/v1/students/'.$noHistory->id, [], $this->headers($admin))->assertNoContent();
        $this->assertSoftDeleted('students', ['id' => $noHistory->id, 'status' => 'archived']);
        $this->getJson('/api/v1/students/'.$noHistory->id, $this->headers($admin))->assertNotFound();
    }

    public function test_guardian_attachment_transfers_payer_and_validates_access(): void
    {
        $student = Student::factory()->create();
        $first = Guardian::factory()->create();
        $second = Guardian::factory()->create();
        $secretary = $this->role('secretary');
        $data = ['guardian_id' => $first->id, 'relationship' => 'mother', 'is_payer' => true];
        $this->postJson('/api/v1/students/'.$student->id.'/guardians', $data, $this->headers($this->role('accountant')))->assertForbidden();
        $this->postJson('/api/v1/students/'.$student->id.'/guardians', $data, $this->headers($secretary))->assertOk();
        $this->postJson('/api/v1/students/'.$student->id.'/guardians', ['guardian_id' => $second->id, 'relationship' => 'father', 'is_payer' => true], $this->headers($secretary))->assertOk();
        $this->assertDatabaseHas('guardian_student', ['student_id' => $student->id, 'guardian_id' => $first->id, 'is_payer' => false]);
        $this->assertDatabaseHas('guardian_student', ['student_id' => $student->id, 'guardian_id' => $second->id, 'is_payer' => true]);
        $this->postJson('/api/v1/students/'.$student->id.'/guardians', ['guardian_id' => $second->id, 'relationship' => 'invalid'], $this->headers($secretary))->assertUnprocessable();
        $this->assertSame(1, $student->guardians()->wherePivot('is_payer', true)->count());
    }

    public function test_archived_student_cannot_be_enrolled_even_if_not_soft_deleted(): void
    {
        $secretary = $this->role('secretary');
        $student = Student::factory()->create(['status' => 'archived']);
        $year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $payload = ['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_id' => $class->id];
        $this->postJson('/api/v1/enrollments', $payload, $this->headers($secretary))->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $student->delete();
        $this->postJson('/api/v1/enrollments', $payload, $this->headers($secretary))->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $this->assertDatabaseMissing('enrollments', ['student_id' => $student->id]);
    }

    public function test_generic_permissions_cannot_bypass_role_or_cross_family_checks(): void
    {
        $guardian = $this->role('guardian');
        foreach (['view', 'viewAny', 'update', 'create', 'delete'] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $guardian->givePermissionTo($permission);
        }
        $student = Student::factory()->create();
        $this->getJson('/api/v1/students/'.$student->id, $this->headers($guardian))->assertForbidden();
        $this->putJson('/api/v1/students/'.$student->id, $this->input(), $this->headers($guardian))->assertForbidden();
        $this->deleteJson('/api/v1/students/'.$student->id, [], $this->headers($guardian))->assertForbidden();
        $this->getJson('/api/v1/guardians', $this->headers($guardian))->assertForbidden();
    }
}
