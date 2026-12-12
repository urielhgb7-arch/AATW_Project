<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Cash\CashPaymentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class CashPaymentApiTest extends TestCase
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

    private function headers(User $user, ?string $key = null): array
    {
        Auth::forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('us25-test')->plainTextToken,
            'Idempotency-Key' => $key ?? (string) Str::uuid()];
    }

    private function fee(Enrollment $enrollment, int $amount = 100): StudentFee
    {
        return StudentFee::factory()->create(['enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory()->create(['kind' => 'tuition'])->id,
            'amount_due' => $amount, 'amount_paid' => 0, 'status' => StudentFeeStatus::Pending,
            'due_date' => '2030-01-01', 'installment_rank' => null]);
    }

    public function test_cash_records_audited_allocation_and_idempotent_replay(): void
    {
        $user = $this->user('accountant');
        $enrollment = Enrollment::factory()->create(['status' => 'confirmed']);
        $fee = $this->fee($enrollment);
        $key = (string) Str::uuid();
        $data = ['enrollment_id' => $enrollment->id, 'amount' => 100, 'note' => 'Caisse'];
        $response = $this->postJson('/api/v1/payments/cash', $data, $this->headers($user, $key))->assertCreated();
        $this->assertSame('succeeded', $response->json('status'));
        $this->assertSame(100, $fee->fresh()->amount_paid);
        $this->assertSame(100, $response->json('allocations.0.amount'));
        $this->assertMatchesRegularExpression('/^\d{4}-000001$/', $response->json('receipt_number'));
        $again = $this->postJson('/api/v1/payments/cash', $data, $this->headers($user, $key))->assertCreated();
        $this->assertSame($response->json('uuid'), $again->json('uuid'));
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, PaymentAllocation::count());
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('subject_type', Payment::class)->count());
        $this->postJson('/api/v1/payments/cash', [...$data, 'amount' => 50], $this->headers($user, $key))->assertConflict();
    }

    public function test_ceiling_accounts_for_pending_and_rolls_back(): void
    {
        $user = $this->user('admin');
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment);
        Payment::factory()->create(['enrollment_id' => $enrollment->id, 'method' => 'momo', 'amount' => 35, 'status' => PaymentStatus::Pending]);
        $before = DB::table('audit_logs')->count();
        $this->postJson('/api/v1/payments/cash', ['enrollment_id' => $enrollment->id, 'amount' => 66], $this->headers($user))
            ->assertUnprocessable()->assertJsonPath('maximum_payable', 65);
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame(1, Payment::count());
        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertSame(0, DB::table('receipt_counters')->count());
    }

    public function test_roles_validation_and_foreign_target(): void
    {
        $enrollment = Enrollment::factory()->create();
        $this->fee($enrollment);
        $foreign = $this->fee(Enrollment::factory()->create());
        $data = ['enrollment_id' => $enrollment->id, 'amount' => 10];
        $this->postJson('/api/v1/payments/cash', $data)->assertUnauthorized();
        foreach (['secretary', 'guardian'] as $role) {
            $this->postJson('/api/v1/payments/cash', $data, $this->headers($this->user($role)))->assertForbidden();
        }
        $admin = $this->user('admin');
        Auth::forgetGuards();
        $this->postJson('/api/v1/payments/cash', $data, ['Authorization' => 'Bearer '.$admin->createToken('missing')->plainTextToken])->assertUnprocessable();
        $this->postJson('/api/v1/payments/cash', [...$data, 'amount' => 0], $this->headers($admin))->assertUnprocessable();
        $this->postJson('/api/v1/payments/cash', [...$data, 'student_fee_id' => $foreign->id], $this->headers($admin))->assertUnprocessable();
        $this->assertSame(0, Payment::count());
    }

    public function test_guardian_list_and_receipt_are_scoped_and_pdf_is_real(): void
    {
        $a = $this->user('guardian');
        $b = $this->user('guardian');
        $ga = Guardian::factory()->create(['user_id' => $a->id]);
        $gb = Guardian::factory()->create(['user_id' => $b->id]);
        $ea = Enrollment::factory()->create();
        $eb = Enrollment::factory()->create();
        $ga->students()->attach($ea->student_id);
        $gb->students()->attach($eb->student_id);
        $fa = $this->fee($ea);
        $fb = $this->fee($eb);
        $cashier = $this->user('accountant');
        $pa = $this->postJson('/api/v1/payments/cash', ['enrollment_id' => $ea->id, 'amount' => 30], $this->headers($cashier))->assertCreated()->json('uuid');
        $pb = $this->postJson('/api/v1/payments/cash', ['enrollment_id' => $eb->id, 'amount' => 30], $this->headers($cashier))->assertCreated()->json('uuid');
        $list = $this->getJson('/api/v1/payments?per_page=1', $this->headers($a))->assertOk();
        $this->assertSame(1, $list->json('meta.total'));
        $this->assertSame($pa, $list->json('data.0.uuid'));
        $this->getJson('/api/v1/payments/'.$pb.'/receipt', $this->headers($a))->assertForbidden();
        $pdf = $this->get('/api/v1/payments/'.$pa.'/receipt', $this->headers($a))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_filters_pagination_and_porto_novo_day_boundaries(): void
    {
        $admin = $this->user('admin');
        $a = Enrollment::factory()->create();
        $b = Enrollment::factory()->create();
        $a->student->update(['first_name' => 'Anita', 'last_name' => 'Soleil', 'matricule' => 'XXABC']);
        $one = Payment::factory()->create(['enrollment_id' => $a->id, 'method' => 'cash', 'status' => PaymentStatus::Succeeded, 'created_at' => '2026-12-31 23:30:00']);
        $two = Payment::factory()->create(['enrollment_id' => $a->id, 'method' => 'momo', 'status' => PaymentStatus::Pending, 'created_at' => '2027-01-01 22:59:00']);
        Payment::factory()->create(['enrollment_id' => $b->id, 'method' => 'cash', 'status' => PaymentStatus::Pending, 'created_at' => '2027-01-01 23:00:00']);
        $list = $this->getJson('/api/v1/payments?from=2027-01-01&to=2027-01-01&per_page=1', $this->headers($admin))->assertOk();
        $this->assertSame(2, $list->json('meta.total'));
        $this->assertSame($two->uuid, $list->json('data.0.uuid'));
        $this->getJson('/api/v1/payments?q=XXABC&method=cash&status=succeeded&class_id='.$a->class_id, $this->headers($admin))
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.uuid', $one->uuid);
        $this->getJson('/api/v1/payments?from=2027-02-01&to=2027-01-01', $this->headers($admin))->assertUnprocessable();
        $this->getJson('/api/v1/payments?per_page=101', $this->headers($admin))->assertUnprocessable();
    }

    public function test_legacy_momo_receipt_is_issued_once_and_requires_success_and_valid_allocations(): void
    {
        $admin = $this->user('admin');
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'method' => 'momo', 'amount' => 40,
            'status' => PaymentStatus::Succeeded, 'paid_at' => '2026-12-31 23:30:00']);
        PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => 40]);
        $url = '/api/v1/payments/'.$payment->uuid.'/receipt';
        $this->get($url, $this->headers($admin))->assertOk();
        $this->assertSame('2027-000001', $payment->fresh()->receipt_number);
        $snapshot = $payment->fresh()->receipt_snapshot;
        $enrollment->student->update(['first_name' => 'Nom modifié']);
        $this->get($url, $this->headers($admin))->assertOk();
        $this->assertSame($snapshot, $payment->fresh()->receipt_snapshot);
        $this->assertSame(1, (int) DB::table('receipt_counters')->where('year', 2027)->value('last_number'));
        $pending = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'status' => PaymentStatus::Pending]);
        $this->getJson('/api/v1/payments/'.$pending->uuid.'/receipt', $this->headers($admin))->assertConflict();
        $bad = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => 40,
            'status' => PaymentStatus::Succeeded, 'paid_at' => '2026-01-01']);
        $this->getJson('/api/v1/payments/'.$bad->uuid.'/receipt', $this->headers($admin))->assertStatus(503);
        $this->assertNull($bad->fresh()->receipt_number);
    }

    public function test_rollback_restores_counter_payment_and_audit(): void
    {
        $user = $this->user('accountant');
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment);
        $auditBefore = DB::table('audit_logs')->count();
        DB::beginTransaction();
        $payment = app(CashPaymentService::class)->record($user, [
            'idempotency_key' => (string) Str::uuid(), 'enrollment_id' => $enrollment->id, 'amount' => 40,
        ]);
        $number = $payment->receipt_number;
        DB::rollBack();
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame($auditBefore, DB::table('audit_logs')->count());
        $next = app(CashPaymentService::class)->record($user, [
            'idempotency_key' => (string) Str::uuid(), 'enrollment_id' => $enrollment->id, 'amount' => 40,
        ]);
        $this->assertSame($number, $next->receipt_number);
    }

    public function test_key_collision_with_momo_and_fractional_target_are_rejected(): void
    {
        $user = $this->user('accountant');
        $enrollment = Enrollment::factory()->create();
        $this->fee($enrollment);
        $key = (string) Str::uuid();
        Payment::factory()->create(['received_by' => $user->id, 'enrollment_id' => $enrollment->id,
            'idempotency_key' => $key, 'method' => 'momo', 'status' => PaymentStatus::Pending]);
        $this->postJson('/api/v1/payments/cash', ['enrollment_id' => $enrollment->id, 'amount' => 10], $this->headers($user, $key))->assertConflict();
        $this->postJson('/api/v1/payments/cash', ['enrollment_id' => $enrollment->id, 'amount' => 10, 'student_fee_id' => 1.5], $this->headers($user))->assertUnprocessable();
        $this->assertSame(1, Payment::count());
    }

    public function test_receipt_data_is_database_immutable_and_refunded_payment_returns_409(): void
    {
        $admin = $this->user('admin');
        $enrollment = Enrollment::factory()->create();
        $this->fee($enrollment);
        $uuid = $this->postJson('/api/v1/payments/cash', ['enrollment_id' => $enrollment->id, 'amount' => 25], $this->headers($admin))->assertCreated()->json('uuid');
        $payment = Payment::where('uuid', $uuid)->firstOrFail();
        try {
            DB::transaction(fn () => $payment->forceFill(['receipt_number' => '2026-999999'])->save());
            $this->fail('Le reçu émis ne doit pas pouvoir être modifié.');
        } catch (QueryException $e) {
            $this->assertSame('23514', (string) $e->getCode());
        }
        $payment->refresh()->update(['status' => PaymentStatus::Refunded]);
        $this->getJson('/api/v1/payments/'.$uuid.'/receipt', $this->headers($admin))->assertConflict();
    }

    public function test_no_role_unknown_receipt_and_malformed_inputs(): void
    {
        $unknown = User::factory()->create();
        $enrollment = Enrollment::factory()->create();
        $fee = $this->fee($enrollment);
        $valid = ['enrollment_id' => $enrollment->id, 'amount' => 5];
        $this->postJson('/api/v1/payments/cash', $valid, $this->headers($unknown))->assertForbidden();
        $this->getJson('/api/v1/payments', $this->headers($unknown))->assertForbidden();
        $admin = $this->user('admin');
        $pending = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'status' => PaymentStatus::Pending]);
        $this->getJson('/api/v1/payments/'.$pending->uuid.'/receipt', $this->headers($unknown))->assertForbidden();
        $this->getJson('/api/v1/payments/'.Str::uuid().'/receipt', $this->headers($admin))->assertNotFound();
        $this->postJson('/api/v1/payments/cash', [...$valid, 'amount' => 2147483648], $this->headers($admin))->assertUnprocessable();
        $this->postJson('/api/v1/payments/cash', [...$valid, 'amount' => 0.0000000000000001], $this->headers($admin))->assertUnprocessable();
        $this->postJson('/api/v1/payments/cash', [...$valid, 'note' => "nul\0texte"], $this->headers($admin))->assertUnprocessable();
        $this->assertSame(0, $fee->fresh()->amount_paid);
    }
}
