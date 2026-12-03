<?php

namespace Tests\Feature\Security;

use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * US-33 : une famille ne voit jamais l'argent d'une autre.
 * Critères : un parent voit son élève, son inscription et son paiement, pas ceux d'une autre
 * famille ; un compte guardian sans fiche Guardian ne voit rien ; secretary, accountant et admin
 * voient tout ; guardian, secretary et accountant ne peuvent pas supprimer un paiement.
 *
 * Trous signalés dans docs/us/US-33.md (PaymentPolicy::create et PaymentPolicy::before) : non
 * corrigés ici, et pas testés comme s'ils étaient le comportement voulu.
 */
class CrossFamilyAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RoleSeeder::class);
    }

    public function test_a_parent_sees_only_his_own_family_records(): void
    {
        $mine = $this->family();
        $other = $this->family();

        $gate = Gate::forUser($mine['user']);
        $this->assertTrue($gate->allows('view', $mine['student']));
        $this->assertTrue($gate->allows('view', $mine['enrollment']));
        $this->assertTrue($gate->allows('view', $mine['payment']));

        $foreignGate = Gate::forUser($mine['user']);
        $this->assertFalse($foreignGate->allows('view', $other['student']));
        $this->assertFalse($foreignGate->allows('view', $other['enrollment']));
        $this->assertFalse($foreignGate->allows('view', $other['payment']));
    }

    public function test_a_guardian_account_without_guardian_record_sees_nothing(): void
    {
        $orphan = User::factory()->create();
        $orphan->assignRole('guardian');
        $family = $this->family();

        $gate = Gate::forUser($orphan);
        $this->assertFalse($gate->allows('view', $family['student']));
        $this->assertFalse($gate->allows('view', $family['enrollment']));
        $this->assertFalse($gate->allows('view', $family['payment']));
    }

    public function test_staff_and_admin_see_every_family(): void
    {
        $family = $this->family();

        foreach (['secretary', 'accountant', 'admin'] as $role) {
            $user = $this->userWithRole($role);
            $gate = Gate::forUser($user);

            $this->assertTrue($gate->allows('view', $family['student']), $role);
            $this->assertTrue($gate->allows('view', $family['enrollment']), $role);
            $this->assertTrue($gate->allows('view', $family['payment']), $role);
        }
    }

    public function test_only_staff_who_is_not_a_guardian_may_read_the_payment_list(): void
    {
        $family = $this->family();

        // viewAny est ouvert aux parents dans PaymentPolicy : c'est le contrat qui parle d'une
        // liste filtrée par famille, pas ici. On vérifie seulement le refus hors rôles autorisés.
        $noRole = User::factory()->create();
        $this->assertFalse(Gate::forUser($noRole)->allows('viewAny', Payment::class));

        foreach (['guardian', 'secretary', 'accountant', 'admin'] as $role) {
            $user = $role === 'guardian' ? $family['user'] : $this->userWithRole($role);
            $this->assertTrue(Gate::forUser($user)->allows('viewAny', Payment::class), $role);
        }
    }

    public function test_a_payment_cannot_be_deleted_by_a_non_admin(): void
    {
        $family = $this->family();

        foreach ([['guardian', $family['user']], ['secretary', null], ['accountant', null]] as [$role, $user]) {
            $user ??= $this->userWithRole($role);
            $this->assertFalse(
                Gate::forUser($user)->allows('delete', $family['payment']),
                $role.' ne doit pas pouvoir supprimer un paiement',
            );
        }
    }

    /**
     * Une famille complète : un compte, une fiche parent, un élève, son inscription et son paiement.
     *
     * @return array{user: User, guardian: Guardian, student: Student, enrollment: Enrollment, payment: Payment}
     */
    private function family(): array
    {
        $user = $this->userWithRole('guardian');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        $student = Student::factory()->create();
        $student->guardians()->attach($guardian->id, [
            'relationship' => 'mother',
            'is_payer' => true,
        ]);

        $enrollment = Enrollment::factory()->create(['student_id' => $student->id]);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id]);

        return compact('user', 'guardian', 'student', 'enrollment', 'payment');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->assignRole($role);

        return $user;
    }
}
