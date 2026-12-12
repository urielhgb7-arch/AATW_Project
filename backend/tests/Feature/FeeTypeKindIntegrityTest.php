<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\StudentFee;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class FeeTypeKindIntegrityTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    public function test_kind_can_change_before_use_and_other_fields_can_change_after_use(): void
    {
        $type = FeeType::factory()->create(['kind' => 'general']);
        $type->update(['kind' => 'tuition']);
        $fee = StudentFee::factory()->create(['fee_type_id' => $type->id]);

        $type->update(['label' => 'Nouveau libellé', 'is_mandatory' => true]);

        $this->assertSame('tuition', $type->fresh()->kind);
        $this->assertSame('Nouveau libellé', $type->fresh()->label);
        $this->assertSame('tuition', DB::table('student_fees')->where('id', $fee->id)->value('fee_kind_snapshot'));
    }

    public function test_used_kind_change_returns_validation_error_without_changing_it(): void
    {
        $type = FeeType::factory()->create(['kind' => 'registration']);
        StudentFee::factory()->create(['fee_type_id' => $type->id]);

        try {
            $type->update(['kind' => 'general']);
            $this->fail('Une erreur de validation était attendue.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('kind', $exception->errors());
            $this->assertSame(422, $exception->status);
        }

        $this->assertSame('registration', $type->fresh()->kind);
    }

    public function test_database_rejects_bulk_kind_change_even_without_model_events(): void
    {
        $type = FeeType::factory()->create(['kind' => 'registration']);
        StudentFee::factory()->create(['fee_type_id' => $type->id]);

        try {
            DB::transaction(fn () => DB::table('fee_types')->where('id', $type->id)->update(['kind' => 'general']));
            $this->fail('La contrainte PostgreSQL aurait dû refuser le changement.');
        } catch (QueryException $exception) {
            // 23503 (PostgreSQL ≤ 16) ou 23001 (versions récentes).
            $this->assertContains($exception->getCode(), ['23503', '23001']);
        }

        $this->assertSame('registration', $type->fresh()->kind);
    }

    public function test_database_does_not_allow_forging_the_snapshot(): void
    {
        $type = FeeType::factory()->create(['kind' => 'registration']);
        $fee = StudentFee::factory()->create(['fee_type_id' => $type->id]);

        try {
            DB::transaction(fn () => DB::table('student_fees')->where('id', $fee->id)->update(['fee_kind_snapshot' => 'general']));
            $this->fail('La contrainte PostgreSQL aurait dû refuser la modification.');
        } catch (QueryException $exception) {
            // 23503 (PostgreSQL ≤ 16) ou 23001 (versions récentes).
            $this->assertContains($exception->getCode(), ['23503', '23001']);
        }

        $this->assertSame('registration', DB::table('student_fees')->where('id', $fee->id)->value('fee_kind_snapshot'));
    }

    public function test_migration_rollback_and_reapply_preserve_existing_rows_and_backfill_the_snapshot(): void
    {
        $type = FeeType::factory()->create(['kind' => 'tuition']);
        $fee = StudentFee::factory()->create(['fee_type_id' => $type->id]);
        $migration = require database_path('migrations/2026_12_02_000001_freeze_billed_fee_type_kinds.php');

        $migration->down();
        $this->assertDatabaseHas('student_fees', ['id' => $fee->id, 'fee_type_id' => $type->id]);
        $migration->up();

        $this->assertSame('tuition', DB::table('student_fees')->where('id', $fee->id)->value('fee_kind_snapshot'));
        $this->assertSame('tuition', $type->fresh()->kind);
    }

    public function test_changing_a_fee_type_updates_its_snapshot_automatically(): void
    {
        $first = FeeType::factory()->create(['kind' => 'registration']);
        $second = FeeType::factory()->create(['kind' => 'general']);
        $enrollment = Enrollment::factory()->create();
        $fee = StudentFee::factory()->create(['fee_type_id' => $first->id, 'enrollment_id' => $enrollment->id]);

        $fee->update(['fee_type_id' => $second->id]);

        $this->assertSame('general', DB::table('student_fees')->where('id', $fee->id)->value('fee_kind_snapshot'));
        $this->assertSame($second->id, $fee->fresh()->fee_type_id);
    }
}
