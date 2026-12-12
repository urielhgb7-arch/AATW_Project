<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\StudentFeeStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class OpenFeesSearchTest extends TestCase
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
        CarbonImmutable::setTestNow('2027-01-01 23:30:00 UTC');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function api(string $path, ?User $user, array $query = [])
    {
        Auth::forgetGuards();
        $headers = $user ? ['Authorization' => 'Bearer '.$user->createToken('us36')->plainTextToken] : [];

        return $this->getJson('/api/v1/stats/'.$path.($query ? '?'.http_build_query($query) : ''), $headers);
    }

    private function fee(Enrollment $enrollment, array $values): StudentFee
    {
        $fee = StudentFee::factory()->create(array_merge([
            'enrollment_id' => $enrollment->id, 'fee_type_id' => FeeType::factory(),
            'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending, 'due_date' => null,
        ], $values));
        if ($fee->amount_paid > 0) {
            $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id,
                'amount' => $fee->amount_paid, 'status' => PaymentStatus::Succeeded, 'paid_at' => '2026-11-01 12:00:00']);
            PaymentAllocation::factory()->create(['payment_id' => $payment->id,
                'student_fee_id' => $fee->id, 'amount' => $fee->amount_paid]);
        }

        return $fee;
    }

    public function test_roles_and_invalid_filters(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $other = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $other->id]);
        foreach (['open-fees', 'overdue'] as $route) {
            $this->api($route, null)->assertUnauthorized();
            foreach (['secretary', 'guardian'] as $role) {
                $this->api($route, $this->user($role))->assertForbidden();
            }
            foreach (['admin', 'accountant'] as $role) {
                $this->api($route, $this->user($role))->assertOk();
            }
        }
        $user = $this->user('admin');
        $this->api('open-fees', $user, ['class_id' => $class->id])->assertUnprocessable();
        $this->api('open-fees', $user, ['status' => 'paid'])->assertUnprocessable();
        $this->api('open-fees', $user, ['from' => '2027-01-02', 'to' => '2027-01-01'])->assertUnprocessable();
        $this->api('open-fees', $user, ['per_page' => 101])->assertUnprocessable();
        $this->api('overdue', $user, ['q' => str_repeat('a', 256)])->assertUnprocessable();
        $this->api('open-fees', $user, ['q' => "A\0B"])->assertUnprocessable();
    }

    public function test_filters_totals_pagination_and_literal_family_search_without_duplicates(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $otherClass = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $a = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $b = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $otherClass->id]);
        $cancelled = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'cancelled']);
        $deleted = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $deleted->delete();
        $a->student->update(['first_name' => 'Alice', 'last_name' => 'Soleil', 'matricule' => 'A%1']);
        $b->student->update(['first_name' => 'Bob', 'last_name' => 'Lune', 'matricule' => 'B_2']);
        foreach (['Famille Dossou', 'Famille Dossou secondaire'] as $name) {
            Guardian::factory()->create(['full_name' => $name])->students()->attach($a->student_id);
        }
        $this->fee($a, ['status' => StudentFeeStatus::Overdue, 'amount_paid' => 20, 'due_date' => '2026-12-01']);
        $this->fee($a, ['amount_due' => 50]);
        $this->fee($b, ['status' => StudentFeeStatus::Partial, 'amount_paid' => 40, 'due_date' => '2027-03-01']);
        $this->fee($cancelled, []);
        $this->fee($deleted, []);
        $this->fee($a, ['status' => StudentFeeStatus::Waived]);
        $this->fee($a, ['amount_due' => 0]); // Une ligne gratuite n'a pas de solde ouvert.
        $user = $this->user('accountant');
        $this->api('open-fees', $user, ['per_page' => 1])->assertOk()->assertJsonPath('total_remaining', 190)
            ->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data');
        $this->api('open-fees', $user, ['per_page' => 1, 'page' => 9])->assertOk()->assertJsonPath('total_remaining', 190)->assertJsonCount(0, 'data');
        $this->api('open-fees', $user, ['q' => 'famille dossou'])->assertOk()->assertJsonPath('total_remaining', 130)->assertJsonPath('meta.total', 2);
        $this->api('open-fees', $user, ['q' => '%'])->assertOk()->assertJsonPath('meta.total', 2);
        $this->api('open-fees', $user, ['q' => '_'])->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('open-fees', $user, ['q' => '\\'])->assertOk()->assertJsonPath('meta.total', 0);
        $this->api('open-fees', $user, ['q' => 'Alice Soleil', 'status' => 'overdue', 'class_id' => $class->id,
            'from' => '2026-12-01', 'to' => '2026-12-01'])->assertOk()->assertJsonPath('total_remaining', 80);
        $this->api('open-fees', $user, ['from' => '2026-12-01', 'to' => '2027-03-01'])->assertOk()->assertJsonPath('total_remaining', 140);
        $this->api('overdue', $user, ['q' => 'dossou'])->assertOk()->assertJsonPath('total_overdue', 80)->assertJsonPath('meta.total', 1);
        $this->api('overdue', $user, ['q' => 'Bob'])->assertOk()->assertJsonPath('total_overdue', 0);
        $this->api('overdue', $user)->assertOk()->assertJsonPath('total_overdue', 80);
    }

    public function test_inconsistent_open_fee_fails_closed(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id]);
        $fee = $this->fee($enrollment, ['status' => StudentFeeStatus::Partial, 'amount_paid' => 20]);
        $fee->update(['amount_paid' => 30]);
        $this->api('open-fees', $this->user('admin'))->assertStatus(503);
    }

    public function test_processed_refund_fails_closed_without_guessing_its_allocation(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id]);
        $fee = $this->fee($enrollment, ['status' => StudentFeeStatus::Partial, 'amount_paid' => 20]);
        $payment = Payment::query()->whereHas('allocations', fn ($q) => $q->where('student_fee_id', $fee->id))->firstOrFail();
        Refund::factory()->create(['payment_id' => $payment->id, 'amount' => 10,
            'status' => RefundStatus::Processed, 'processed_at' => '2026-12-31 10:00:00']);
        $this->api('open-fees', $this->user('accountant'))->assertStatus(503);
    }
}
