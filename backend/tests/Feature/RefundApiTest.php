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
use App\Notifications\RefundProcessedNotification;
use App\Services\Payments\PaymentAllocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

/** US-26 : circuit, droits, plafond, idempotence, soldes et statistiques. */
class RefundApiTest extends TestCase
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
        Notification::fake();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function headers(User $user): array
    {
        Auth::forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('us26-test')->plainTextToken,
            'Idempotency-Key' => (string) Str::uuid()];
    }

    private function enrollment(): Enrollment
    {
        $year = AcademicYear::query()->where('is_current', true)->first()
            ?? AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);

        return Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'confirmed']);
    }

    private function fee(Enrollment $enrollment, int $amount, string $dueDate = '2030-01-01'): StudentFee
    {
        return StudentFee::factory()->create(['enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory()->create(['kind' => 'tuition'])->id,
            'amount_due' => $amount, 'amount_paid' => 0, 'status' => StudentFeeStatus::Pending,
            'due_date' => $dueDate, 'installment_rank' => null]);
    }

    private function cash(Enrollment $enrollment, int $amount): string
    {
        return $this->postJson('/api/v1/payments/cash', ['enrollment_id' => $enrollment->id, 'amount' => $amount],
            $this->headers($this->user('accountant')))->assertCreated()->json('uuid');
    }

    private function requestRefund(User $user, string $uuid, int $amount)
    {
        return $this->postJson('/api/v1/refunds', ['payment_uuid' => $uuid, 'amount' => $amount, 'reason' => 'Trop-perçu'], $this->headers($user));
    }

    private function approve(User $user, int $id)
    {
        return $this->postJson("/api/v1/refunds/{$id}/approve", [], $this->headers($user));
    }

    private function process(User $user, int $id, string $ref = 'CAISSE-0001')
    {
        return $this->postJson("/api/v1/refunds/{$id}/process", ['provider_ref' => $ref], $this->headers($user));
    }

    private function assertStatsAvailable(int $amountPaid, int $refunds): void
    {
        Auth::forgetGuards();
        $this->getJson('/api/v1/stats/overview', ['Authorization' => 'Bearer '.$this->user('admin')->createToken('stats')->plainTextToken])
            ->assertOk()->assertJsonPath('amount_paid', $amountPaid)->assertJsonPath('refunds_processed', $refunds);
    }

    public function test_full_cycle_debits_latest_allocations_first_keeps_history_and_stats_stay_available(): void
    {
        $enrollment = $this->enrollment();
        $first = $this->fee($enrollment, 60, '2030-01-01');
        $second = $this->fee($enrollment, 40, '2030-02-01');
        $uuid = $this->cash($enrollment, 100);
        $allocations = PaymentAllocation::query()->orderBy('id')->get();
        $this->assertSame([$first->id, $second->id], $allocations->pluck('student_fee_id')->all());

        $accountant = $this->user('accountant');
        $admin = $this->user('admin');
        $created = $this->requestRefund($accountant, $uuid, 70)->assertCreated()
            ->assertJsonPath('status', 'requested')->assertJsonPath('payment_uuid', $uuid)
            ->assertJsonPath('amount', 70)->assertJsonPath('requested_by', $accountant->name)
            ->assertJsonPath('approved_by', null);
        $id = $created->json('id');

        $this->approve($admin, $id)->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('approved_by', $admin->name);
        $this->process($accountant, $id)->assertOk()->assertJsonPath('status', 'processed')
            ->assertJsonPath('provider_ref', 'CAISSE-0001');
        $this->assertNotNull(Refund::find($id)->processed_at);

        // La dernière allocation (ligne 2) est vidée d'abord, puis 30 sur la ligne 1.
        $this->assertSame(0, $second->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Pending, $second->fresh()->status);
        $this->assertSame(30, $first->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Partial, $first->fresh()->status);
        $this->assertSame(PaymentStatus::Succeeded, Payment::first()->status);
        $this->assertSame(2, PaymentAllocation::count());
        $this->assertSame(100, (int) PaymentAllocation::sum('amount'));
        $this->assertStatsAvailable(30, 70);
        Notification::assertSentTimes(RefundProcessedNotification::class, 0); // aucun parent rattaché

        // Le solde restant (30) est remboursé : le paiement passe en refunded.
        $last = $this->requestRefund($accountant, $uuid, 30)->assertCreated()->json('id');
        $this->approve($admin, $last)->assertOk();
        $this->process($admin, $last, 'CAISSE-0002')->assertOk();
        $this->assertSame(0, $first->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Pending, $first->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded, Payment::first()->status);
        $this->assertStatsAvailable(0, 100);
        $this->requestRefund($accountant, $uuid, 1)->assertUnprocessable()->assertJsonValidationErrors('payment_uuid');
    }

    public function test_overdue_line_becomes_overdue_again_and_guardian_is_notified(): void
    {
        $enrollment = $this->enrollment();
        $fee = $this->fee($enrollment, 100, '2020-01-01');
        $parent = $this->user('guardian');
        Guardian::factory()->create(['user_id' => $parent->id])->students()->attach($enrollment->student_id);
        $uuid = $this->cash($enrollment, 100);
        $id = $this->requestRefund($this->user('accountant'), $uuid, 40)->json('id');
        $this->approve($this->user('admin'), $id)->assertOk();
        $this->process($this->user('accountant'), $id)->assertOk();
        $this->assertSame(60, $fee->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
        Notification::assertSentTimes(RefundProcessedNotification::class, 1);
        $this->assertStatsAvailable(60, 40);
    }

    public function test_reject_requires_reason_and_closes_the_request(): void
    {
        $enrollment = $this->enrollment();
        $this->fee($enrollment, 100);
        $uuid = $this->cash($enrollment, 100);
        $admin = $this->user('admin');
        $id = $this->requestRefund($this->user('accountant'), $uuid, 100)->json('id');
        $this->postJson("/api/v1/refunds/{$id}/reject", [], $this->headers($admin))->assertUnprocessable();
        $this->postJson("/api/v1/refunds/{$id}/reject", ['reason' => 'Pas de justificatif'], $this->headers($admin))
            ->assertOk()->assertJsonPath('status', 'rejected')->assertJsonPath('rejection_reason', 'Pas de justificatif');
        $this->approve($admin, $id)->assertConflict();
        $this->process($admin, $id)->assertConflict();
        // Un refus libère le plafond.
        $this->requestRefund($this->user('accountant'), $uuid, 100)->assertCreated();
    }

    public function test_roles_follow_the_contract_and_requester_cannot_approve(): void
    {
        $enrollment = $this->enrollment();
        $this->fee($enrollment, 100);
        $uuid = $this->cash($enrollment, 100);
        $admin = $this->user('admin');
        Auth::forgetGuards();
        $this->postJson('/api/v1/refunds', [])->assertUnauthorized();
        foreach (['secretary', 'guardian'] as $role) {
            $this->requestRefund($this->user($role), $uuid, 10)->assertForbidden();
        }
        $this->getJson('/api/v1/refunds', $this->headers($this->user('secretary')))->assertForbidden();

        $own = $this->requestRefund($admin, $uuid, 10)->assertCreated()->json('id');
        $this->approve($admin, $own)->assertForbidden();
        foreach (['accountant', 'secretary', 'guardian'] as $role) {
            $this->approve($this->user($role), $own)->assertForbidden();
            $this->postJson("/api/v1/refunds/{$own}/reject", ['reason' => 'x'], $this->headers($this->user($role)))->assertForbidden();
        }
        $this->approve($this->user('admin'), $own)->assertOk();
        foreach (['secretary', 'guardian'] as $role) {
            $this->process($this->user($role), $own)->assertForbidden();
        }
        $this->process($this->user('accountant'), $own)->assertOk();
    }

    public function test_guardian_lists_only_refunds_of_own_children(): void
    {
        $mine = $this->enrollment();
        $other = $this->enrollment();
        $this->fee($mine, 100);
        $this->fee($other, 100);
        $parent = $this->user('guardian');
        Guardian::factory()->create(['user_id' => $parent->id])->students()->attach($mine->student_id);
        $accountant = $this->user('accountant');
        $this->requestRefund($accountant, $this->cash($mine, 100), 10)->assertCreated();
        $this->requestRefund($accountant, $this->cash($other, 100), 20)->assertCreated();

        $this->getJson('/api/v1/refunds', $this->headers($parent))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.amount', 10);
        $this->getJson('/api/v1/refunds?status=requested&per_page=1', $this->headers($accountant))->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/refunds?status=bogus', $this->headers($accountant))->assertUnprocessable();
    }

    public function test_amount_cannot_exceed_what_remains_refundable(): void
    {
        $enrollment = $this->enrollment();
        $this->fee($enrollment, 100);
        $uuid = $this->cash($enrollment, 100);
        $accountant = $this->user('accountant');
        $this->requestRefund($accountant, $uuid, 101)->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->requestRefund($accountant, $uuid, 60)->assertCreated();
        // Une demande en attente réserve sa part : 60 + 50 > 100.
        $this->requestRefund($accountant, $uuid, 50)->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->requestRefund($accountant, $uuid, 40)->assertCreated();
        $this->requestRefund($accountant, $uuid, 0)->assertUnprocessable();
        $this->requestRefund($accountant, (string) Str::uuid(), 1)->assertUnprocessable()->assertJsonValidationErrors('payment_uuid');
        $this->assertSame(2, Refund::count());
    }

    public function test_double_processing_is_idempotent_and_never_debits_twice(): void
    {
        $enrollment = $this->enrollment();
        $fee = $this->fee($enrollment, 100);
        $uuid = $this->cash($enrollment, 100);
        $accountant = $this->user('accountant');
        $id = $this->requestRefund($accountant, $uuid, 40)->json('id');
        $this->process($accountant, $id)->assertConflict(); // pas encore approuvé
        $this->approve($this->user('admin'), $id)->assertOk();
        $this->process($accountant, $id)->assertOk();
        $audits = DB::table('audit_logs')->count();
        $this->process($accountant, $id)->assertOk()->assertJsonPath('status', 'processed');
        $this->process($accountant, $id, 'AUTRE-REF')->assertConflict();
        $this->approve($this->user('admin'), $id)->assertConflict();
        $this->assertSame(60, $fee->fresh()->amount_paid);
        $this->assertSame($audits, DB::table('audit_logs')->count());
        Notification::assertSentTimes(RefundProcessedNotification::class, 0);
    }

    public function test_refund_then_new_payment_and_replay_keep_balances_exact(): void
    {
        $enrollment = $this->enrollment();
        $fee = $this->fee($enrollment, 100);
        $uuid = $this->cash($enrollment, 100);
        $accountant = $this->user('accountant');
        $id = $this->requestRefund($accountant, $uuid, 30)->json('id');
        $this->approve($this->user('admin'), $id)->assertOk();
        $this->process($accountant, $id)->assertOk();

        // Un replay du répartiteur sur le paiement remboursé ne recrédite pas la ligne (US-23).
        app(PaymentAllocator::class)->allocate(Payment::query()->where('uuid', $uuid)->first());
        $this->assertSame(70, $fee->fresh()->amount_paid);

        // Le solde libéré est de nouveau payable, et les statistiques restent cohérentes.
        $this->cash($enrollment, 30);
        $this->assertSame(100, $fee->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Paid, $fee->fresh()->status);
        $this->assertStatsAvailable(100, 30);

        // Le remboursement d'un paiement complète toujours le second : 70 restent remboursables sur le premier.
        $this->requestRefund($accountant, $uuid, 71)->assertUnprocessable();
        $this->requestRefund($accountant, $uuid, 70)->assertCreated();
    }

    public function test_momo_refund_is_checked_with_the_gateway_outside_the_transaction(): void
    {
        config(['momo.driver' => 'fake', 'services.momo.driver' => 'fake']);
        $enrollment = $this->enrollment();
        $fee = $this->fee($enrollment, 100);
        $fee->forceFill(['amount_paid' => 100, 'status' => StudentFeeStatus::Paid])->save();
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'method' => 'momo',
            'amount' => 100, 'status' => PaymentStatus::Succeeded, 'paid_at' => now()]);
        PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => 100]);
        $accountant = $this->user('accountant');
        $id = $this->requestRefund($accountant, $payment->uuid, 100)->json('id');
        $this->approve($this->user('admin'), $id)->assertOk();

        // Le simulateur répond FAILED pour une référence terminée par 99.
        $this->process($accountant, $id, 'MOMO-TRANSFER-99')->assertConflict();
        $this->assertSame(100, $fee->fresh()->amount_paid);
        $this->assertSame('approved', Refund::find($id)->status->value);

        $this->process($accountant, $id, 'MOMO-TRANSFER-42')->assertOk()->assertJsonPath('provider_ref', 'MOMO-TRANSFER-42');
        $this->assertSame(0, $fee->fresh()->amount_paid);
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertStatsAvailable(0, 100);
    }

    public function test_every_step_is_audited(): void
    {
        $enrollment = $this->enrollment();
        $fee = $this->fee($enrollment, 100);
        $uuid = $this->cash($enrollment, 100);
        $accountant = $this->user('accountant');
        $id = $this->requestRefund($accountant, $uuid, 100)->json('id');
        $this->approve($this->user('admin'), $id)->assertOk();
        $this->process($accountant, $id)->assertOk();

        $refundLogs = DB::table('audit_logs')->where('subject_type', Refund::class)->where('subject_id', $id)->get();
        $this->assertGreaterThanOrEqual(3, $refundLogs->count());
        $this->assertTrue(DB::table('audit_logs')->where('subject_type', StudentFee::class)->where('subject_id', $fee->id)
            ->whereRaw("new_values->>'amount_paid' = '0'")->exists());
        $payment = Payment::query()->where('uuid', $uuid)->first();
        $this->assertTrue(DB::table('audit_logs')->where('subject_type', Payment::class)->where('subject_id', $payment->id)
            ->whereRaw("new_values->>'status' = 'refunded'")->exists());
        $this->assertSame(RefundStatus::Processed, Refund::find($id)->status);
    }
}
