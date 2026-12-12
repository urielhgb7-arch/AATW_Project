<?php

namespace Tests\Feature;

use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\StudentFee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** US-15 : GET /enrollments/{id}/statement, appelé par l'espace parent (US-31). */
class EnrollmentStatementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['admin', 'accountant', 'secretary', 'guardian'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function statement(Enrollment $enrollment, ?User $user)
    {
        Auth::forgetGuards();
        $headers = $user ? ['Authorization' => 'Bearer '.$user->createToken('us15')->plainTextToken] : [];

        return $this->getJson("/api/v1/enrollments/{$enrollment->id}/statement", $headers);
    }

    private function fee(Enrollment $enrollment, string $label, int $due, int $paid, StudentFeeStatus $status, string $date, ?int $rank = null): StudentFee
    {
        return StudentFee::factory()->create(['enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory()->create(['kind' => 'tuition', 'label' => $label])->id,
            'amount_due' => $due, 'amount_paid' => $paid, 'status' => $status, 'due_date' => $date, 'installment_rank' => $rank]);
    }

    public function test_statement_lines_and_totals_follow_the_contract(): void
    {
        $enrollment = Enrollment::factory()->create(['status' => 'confirmed']);
        $this->fee($enrollment, 'Scolarité', 50000, 20000, StudentFeeStatus::Overdue, '2020-10-15', 1);
        $this->fee($enrollment, 'Inscription', 10000, 10000, StudentFeeStatus::Paid, '2020-09-01');
        $this->fee($enrollment, 'Cantine', 5000, 0, StudentFeeStatus::Waived, '2030-01-01');

        $this->statement($enrollment, $this->user('accountant'))->assertOk()
            ->assertJsonPath('enrollment.id', $enrollment->id)
            ->assertJsonPath('totals', ['due' => 60000, 'paid' => 30000, 'remaining' => 30000, 'overdue' => 30000])
            ->assertJsonPath('lines.0.label', 'Inscription')
            ->assertJsonPath('lines.1.label', 'Scolarité — tranche 1')
            ->assertJsonPath('lines.1.remaining', 30000)
            ->assertJsonPath('lines.1.status', 'overdue')
            ->assertJsonPath('lines.2.status', 'waived')
            ->assertJsonPath('lines.2.remaining', 0);
    }

    public function test_guardian_sees_only_own_children_and_auth_is_required(): void
    {
        $mine = Enrollment::factory()->create();
        $other = Enrollment::factory()->create();
        $parent = $this->user('guardian');
        Guardian::factory()->create(['user_id' => $parent->id])->students()->attach($mine->student_id);

        $this->statement($mine, $parent)->assertOk();
        $this->statement($other, $parent)->assertForbidden();
        $this->statement($mine, null)->assertUnauthorized();
        foreach (['admin', 'secretary'] as $role) {
            $this->statement($mine, $this->user($role))->assertOk()->assertJsonPath('totals.due', 0);
        }
    }
}
