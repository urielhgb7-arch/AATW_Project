<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class CashPaymentTest extends TestCase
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

        foreach (['admin', 'accountant', 'secretary', 'guardian'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    public function test_encaissement_especes_repartit_sur_les_frais(): void
    {
        $secretary = $this->userWithRole('secretary');
        $enrollment = Enrollment::factory()->create();
        $this->fee($enrollment, 'registration', 10000, '2026-01-01');
        $this->fee($enrollment, 'tuition', 20000, '2026-02-01');
        $this->fee($enrollment, 'tuition', 15000, '2026-03-01');

        $response = $this->actingAs($secretary)->postJson('/api/v1/payments/cash', [
            'enrollment_id' => $enrollment->id,
            'amount' => 45000,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('status', 'succeeded');
        $response->assertJsonPath('method', 'cash');
        $response->assertJsonPath('amount', 45000);

        $fees = StudentFee::query()->where('enrollment_id', $enrollment->id)->orderBy('due_date')->get();
        $this->assertSame([10000, 20000, 15000], $fees->pluck('amount_paid')->all());
        $this->assertTrue($fees->every(fn (StudentFee $fee) => $fee->status === StudentFeeStatus::Paid));

        $payment = Payment::query()->where('enrollment_id', $enrollment->id)->sole();
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertSame($secretary->id, $payment->received_by);
        $this->assertNotNull($payment->receipt_number);
        $this->assertSame((int) now()->format('Y'), (int) $payment->receipt_year);
        $this->assertCount(3, $payment->allocations);
    }

    public function test_montant_superieur_au_solde_renvoie_422_avec_max_amount(): void
    {
        $accountant = $this->userWithRole('accountant');
        $enrollment = Enrollment::factory()->create();
        $this->fee($enrollment, 'registration', 10000, '2026-01-01');
        $this->fee($enrollment, 'tuition', 20000, '2026-02-01');

        $response = $this->actingAs($accountant)->postJson('/api/v1/payments/cash', [
            'enrollment_id' => $enrollment->id,
            'amount' => 50000,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('max_amount', 30000);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_deux_encaissements_simultanes_ont_des_numeros_distincts(): void
    {
        $secretary = $this->userWithRole('secretary');
        $enrollmentA = Enrollment::factory()->create();
        $enrollmentB = Enrollment::factory()->create();
        $this->fee($enrollmentA, 'registration', 10000, '2026-01-01');
        $this->fee($enrollmentB, 'registration', 10000, '2026-01-01');

        $first = $this->actingAs($secretary)->postJson('/api/v1/payments/cash', [
            'enrollment_id' => $enrollmentA->id,
            'amount' => 5000,
        ]);
        $second = $this->actingAs($secretary)->postJson('/api/v1/payments/cash', [
            'enrollment_id' => $enrollmentB->id,
            'amount' => 5000,
        ]);

        $first->assertCreated();
        $second->assertCreated();

        $numbers = Payment::query()->orderBy('id')->pluck('receipt_number')->all();
        $this->assertSame(['2026-000001', '2026-000002'], $numbers);
    }

    public function test_guardian_ne_peut_pas_encaisser_un_paiement(): void
    {
        $guardian = $this->userWithRole('guardian');
        $enrollment = Enrollment::factory()->create();
        $this->fee($enrollment, 'registration', 10000, '2026-01-01');

        $response = $this->actingAs($guardian)->postJson('/api/v1/payments/cash', [
            'enrollment_id' => $enrollment->id,
            'amount' => 5000,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_guardian_ne_peut_pas_voir_le_recu_d_un_autre_eleve(): void
    {
        $secretary = $this->userWithRole('secretary');
        $enrollment = Enrollment::factory()->create();
        $this->fee($enrollment, 'registration', 10000, '2026-01-01');

        $this->actingAs($secretary)->postJson('/api/v1/payments/cash', [
            'enrollment_id' => $enrollment->id,
            'amount' => 5000,
        ])->assertCreated();

        $payment = Payment::query()->sole();

        $otherGuardian = $this->userWithRole('guardian');
        Guardian::factory()->create(['user_id' => $otherGuardian->id]);

        $response = $this->actingAs($otherGuardian)->get('/api/v1/payments/'.$payment->uuid.'/receipt');

        $response->assertForbidden();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->syncRoles([$role]);

        return $user;
    }

    private function fee(Enrollment $enrollment, string $kind, int $amount, string $dueDate): StudentFee
    {
        $feeType = FeeType::factory()->create(['kind' => $kind]);

        return StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => $feeType->id,
            'amount_due' => $amount,
            'amount_paid' => 0,
            'due_date' => $dueDate,
            'status' => StudentFeeStatus::Pending,
        ]);
    }
}
