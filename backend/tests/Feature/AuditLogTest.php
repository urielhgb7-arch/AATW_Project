<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\FeeSchedule;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\StudentFee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * US-27 : journal d'audit des opérations sur l'argent.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // ── Écriture du journal ──────────────────────────────────────────────

    public function test_la_creation_d_un_paiement_est_tracee_avec_l_utilisateur_connecte(): void
    {
        $cashier = $this->userWithRole('accountant');
        $this->actingAs($cashier, 'sanctum');

        $payment = Payment::factory()->create(['amount' => 25000]);

        $log = $this->lastLogFor($payment);
        $this->assertSame('created', $log->action);
        $this->assertSame($cashier->id, $log->user_id);
        $this->assertNull($log->old_values);
        $this->assertSame(25000, $log->new_values['amount']);
        $this->assertSame('initiated', $log->new_values['status']);
        $this->assertArrayNotHasKey('created_at', $log->new_values);
    }

    public function test_une_modification_garde_seulement_les_valeurs_changees_avant_et_apres(): void
    {
        $payment = Payment::factory()->create(['amount' => 25000]);

        $payment->update(['status' => PaymentStatus::Succeeded, 'provider_ref' => 'MOMO-123']);

        $log = $this->lastLogFor($payment);
        $this->assertSame('updated', $log->action);
        $this->assertSame(['status' => 'initiated', 'provider_ref' => null], $log->old_values);
        $this->assertSame(['status' => 'succeeded', 'provider_ref' => 'MOMO-123'], $log->new_values);
    }

    public function test_une_sauvegarde_sans_changement_reel_n_est_pas_tracee(): void
    {
        $payment = Payment::factory()->create();
        $before = AuditLog::count();

        $payment->touch();
        $payment->save();

        $this->assertSame($before, AuditLog::count());
    }

    public function test_la_suppression_est_tracee_avec_les_dernieres_valeurs(): void
    {
        $payment = Payment::factory()->create(['amount' => 12000]);
        $id = $payment->id;

        $payment->delete();

        $log = AuditLog::where('subject_type', Payment::class)->where('subject_id', $id)->latest('id')->first();
        $this->assertSame('deleted', $log->action);
        $this->assertSame(12000, $log->old_values['amount']);
        $this->assertNull($log->new_values);
    }

    public function test_un_traitement_automatique_est_trace_sans_utilisateur(): void
    {
        // Webhook MoMo, file d'attente, commande planifiée : personne n'est connecté.
        $payment = Payment::factory()->create();

        $payment->update(['status' => PaymentStatus::Succeeded]);

        $this->assertNull($this->lastLogFor($payment)->user_id);
    }

    public function test_les_remboursements_lignes_de_frais_baremes_et_allocations_sont_traces(): void
    {
        $subjects = [
            Refund::factory()->create(),
            StudentFee::factory()->create(),
            FeeSchedule::factory()->create(),
            PaymentAllocation::factory()->create(),
        ];

        foreach ($subjects as $subject) {
            $this->assertSame('created', $this->lastLogFor($subject)->action, $subject::class);
        }
    }

    public function test_une_operation_annulee_ne_laisse_pas_de_trace(): void
    {
        $payment = Payment::factory()->create(['amount' => 5000]);
        $before = AuditLog::count();

        try {
            DB::transaction(function () use ($payment) {
                $payment->update(['amount' => 9000]);
                throw new RuntimeException('échec simulé');
            });
        } catch (RuntimeException) {
            // attendu
        }

        $this->assertSame($before, AuditLog::count());
    }

    // ── Journal en ajout seul ────────────────────────────────────────────

    public function test_une_ligne_du_journal_ne_se_modifie_pas_par_eloquent(): void
    {
        $log = $this->lastLogFor(Payment::factory()->create());

        $this->expectException(LogicException::class);
        $log->update(['action' => 'falsifie']);
    }

    public function test_une_ligne_du_journal_ne_se_supprime_pas_par_eloquent(): void
    {
        $log = $this->lastLogFor(Payment::factory()->create());

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_le_journal_refuse_aussi_les_modifications_en_sql_direct(): void
    {
        $log = $this->lastLogFor(Payment::factory()->create());

        $this->assertSqlRefused(fn () => DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'falsifie']));
        $this->assertSqlRefused(fn () => DB::table('audit_logs')->where('id', $log->id)->delete());
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'action' => 'created']);
    }

    public function test_supprimer_un_utilisateur_garde_la_trace_sans_auteur(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');
        $log = $this->lastLogFor(Payment::factory()->create());

        $user->delete();

        $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'user_id' => null, 'action' => 'created']);
    }

    public function test_la_migration_se_retire_et_se_remet_sans_perdre_de_lignes(): void
    {
        $log = $this->lastLogFor(Payment::factory()->create());
        $migration = require database_path('migrations/2026_12_02_000001_make_audit_logs_append_only.php');

        $migration->down();
        // Sans le déclencheur, PostgreSQL accepte de nouveau la modification.
        $this->assertSame(1, DB::table('audit_logs')->where('id', $log->id)->update(['updated_at' => now()]));

        $migration->up();
        $this->assertSqlRefused(fn () => DB::table('audit_logs')->where('id', $log->id)->delete());
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }

    // ── API GET /audit-logs ──────────────────────────────────────────────

    public function test_l_api_refuse_un_visiteur_non_connecte(): void
    {
        $this->getJson('/api/v1/audit-logs')->assertStatus(401);
    }

    public function test_l_api_est_reservee_a_l_admin(): void
    {
        foreach (['accountant', 'secretary', 'guardian'] as $role) {
            $this->actingAs($this->userWithRole($role), 'sanctum')
                ->getJson('/api/v1/audit-logs')
                ->assertStatus(403);
        }
    }

    public function test_l_admin_voit_l_historique_d_un_paiement(): void
    {
        $admin = $this->userWithRole('admin');
        $payment = Payment::factory()->create();
        Payment::factory()->create();
        $this->actingAs($admin, 'sanctum');
        $payment->update(['status' => PaymentStatus::Succeeded]);

        $response = $this->getJson("/api/v1/audit-logs?subject=payment&subject_id={$payment->id}");

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.action', 'updated')
            ->assertJsonPath('data.0.subject', 'payment')
            ->assertJsonPath('data.0.subject_id', $payment->id)
            ->assertJsonPath('data.0.user.id', $admin->id)
            ->assertJsonPath('data.0.old_values.status', 'initiated')
            ->assertJsonPath('data.0.new_values.status', 'succeeded')
            ->assertJsonPath('data.1.action', 'created')
            ->assertJsonPath('data.1.user', null)
            ->assertJsonStructure([
                'data' => [['id', 'action', 'subject', 'subject_id', 'user', 'old_values', 'new_values', 'created_at']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }

    public function test_l_admin_filtre_par_auteur_et_par_action(): void
    {
        $admin = $this->userWithRole('admin');
        $cashier = $this->userWithRole('accountant');
        Payment::factory()->create();
        $this->actingAs($cashier, 'sanctum');
        $payment = Payment::factory()->create();
        $payment->update(['amount' => 1]);
        $this->actingAs($admin, 'sanctum');

        $this->getJson("/api/v1/audit-logs?user_id={$cashier->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/audit-logs?user_id={$cashier->id}&action=updated")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.new_values.amount', 1);
    }

    public function test_l_api_pagine(): void
    {
        Payment::factory()->count(3)->create();

        $this->actingAs($this->userWithRole('admin'), 'sanctum')
            ->getJson('/api/v1/audit-logs?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(1, 'data');
    }

    public function test_l_api_rejette_des_filtres_invalides(): void
    {
        $this->actingAs($this->userWithRole('admin'), 'sanctum');

        $this->getJson('/api/v1/audit-logs?subject=user&subject_id=1')
            ->assertStatus(422)->assertJsonValidationErrors('subject');
        $this->getJson('/api/v1/audit-logs?subject=payment')
            ->assertStatus(422)->assertJsonValidationErrors('subject_id');
        $this->getJson('/api/v1/audit-logs?action=processed')
            ->assertStatus(422)->assertJsonValidationErrors('action');
        $this->getJson('/api/v1/audit-logs?per_page=500')
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->getJson('/api/v1/audit-logs?from=2026-12-10&to=2026-12-01')
            ->assertStatus(422)->assertJsonValidationErrors('to');
    }

    // ── Outils ───────────────────────────────────────────────────────────

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function lastLogFor(Model $subject): AuditLog
    {
        return AuditLog::where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->latest('id')
            ->firstOrFail();
    }

    private function assertSqlRefused(callable $operation): void
    {
        try {
            // Le savepoint laisse utilisable la transaction de test PostgreSQL.
            DB::transaction($operation);
            $this->fail('Le journal d’audit a accepté une modification.');
        } catch (QueryException $exception) {
            $this->assertSame('42501', $exception->errorInfo[0] ?? null);
        }
    }
}
