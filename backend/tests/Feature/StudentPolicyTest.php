<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_guardian_ne_peut_pas_voir_un_eleve_d_une_autre_famille(): void
    {
        // Famille A : Alice et son enfant
        $aliceUser = User::factory()->create(['role' => 'guardian']);
        $aliceUser->assignRole('guardian');
        $aliceGuardian = Guardian::factory()->create(['user_id' => $aliceUser->id]);
        $aliceStudent = Student::factory()->create();
        $aliceStudent->guardians()->attach($aliceGuardian->id, [
            'relationship' => 'mother',
            'is_payer' => true,
        ]);

        // Famille B : Bob et son enfant
        $bobUser = User::factory()->create(['role' => 'guardian']);
        $bobUser->assignRole('guardian');
        $bobGuardian = Guardian::factory()->create(['user_id' => $bobUser->id]);
        $bobStudent = Student::factory()->create();
        $bobStudent->guardians()->attach($bobGuardian->id, [
            'relationship' => 'father',
            'is_payer' => true,
        ]);

        // Alice ne peut pas voir l'enfant de Bob (équivalent à un 403)
        $this->assertFalse($aliceUser->can('view', $bobStudent));

        // Alice peut voir son propre enfant
        $this->assertTrue($aliceUser->can('view', $aliceStudent));
    }

    public function test_admin_peut_voir_n_importe_quel_eleve(): void
    {
        $adminUser = User::factory()->create(['role' => 'admin']);
        $adminUser->assignRole('admin');

        $eleve = Student::factory()->create();

        $this->assertTrue($adminUser->can('view', $eleve));
    }
}
