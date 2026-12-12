<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class GuardianUs13MigrationTest extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshLaravelDatabase; }

    public function refreshDatabase(): void
    {
        DisposablePostgres::verify();
        $this->refreshLaravelDatabase();
    }

    private function restoreLegacySchema(): void
    {
        DB::statement('DROP INDEX users_email_lower_us13_unique');
        Schema::table('guardians', fn (Blueprint $table) => $table->dropColumn('email_notifications'));
        DB::statement('ALTER TABLE notification_logs DROP CONSTRAINT notification_logs_guardian_id_foreign');
        DB::statement('ALTER TABLE notification_logs ADD CONSTRAINT notification_logs_guardian_id_foreign FOREIGN KEY (guardian_id) REFERENCES guardians(id) ON DELETE CASCADE');
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_13_000001_guardian_preferences_and_email_identity.php');
    }

    public function test_existing_data_survives_upgrade_and_history_is_protected(): void
    {
        $this->restoreLegacySchema();
        $user = User::factory()->create(['email' => 'legacy@example.test']);
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        $log = NotificationLog::factory()->create(['guardian_id' => $guardian->id]);
        $this->migration()->up();
        $this->assertDatabaseHas('guardians', ['id' => $guardian->id, 'email_notifications' => true]);
        $this->assertDatabaseHas('notification_logs', ['id' => $log->id, 'guardian_id' => $guardian->id]);
        try {
            DB::transaction(fn () => DB::table('guardians')->where('id', $guardian->id)->delete());
            $this->fail('La contrainte doit protéger le journal.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
        }
        try {
            $this->migration()->down();
            $this->fail('Le rollback destructif doit être refusé.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('refusé', $e->getMessage());
        }
        $this->assertDatabaseHas('notification_logs', ['id' => $log->id]);
    }

    public function test_case_insensitive_duplicate_prevents_upgrade_without_mutating_data(): void
    {
        $this->restoreLegacySchema();
        User::factory()->create(['email' => 'duplicate@example.test']);
        User::factory()->create(['email' => 'DUPLICATE@example.test']);
        try {
            $this->migration()->up();
            $this->fail('La migration doit refuser les doublons.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('doublon', $e->getMessage());
        }
        $this->assertSame(2, User::query()->whereRaw('lower(email) = ?', ['duplicate@example.test'])->count());
        $this->assertFalse(Schema::hasColumn('guardians', 'email_notifications'));
    }
}
