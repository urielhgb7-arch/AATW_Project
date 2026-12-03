<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

class ReferenceAuditIntegrationTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshLaravelDatabase;
    }
    use UsesReferenceTestDatabase;

    public function refreshDatabase(): void
    {
        $this->assertReferenceTestConnection();
        $this->refreshLaravelDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RoleSeeder::class);
    }

    public function test_reference_api_records_the_actor_and_the_schedule_lifecycle(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'sanctum');
        $year = AcademicYear::factory()->create();
        $type = FeeType::factory()->create();
        $data = ['academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '6e', 'amount' => 10000];

        $id = $this->postJson('/api/v1/fee-schedules', $data)->assertCreated()->json('id');
        $this->putJson('/api/v1/fee-schedules/'.$id, [...$data, 'amount' => 20000])->assertOk();
        $this->deleteJson('/api/v1/fee-schedules/'.$id)->assertNoContent();

        $logs = AuditLog::query()->where('subject_type', FeeSchedule::class)->where('subject_id', $id)->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('action')->all());
        $this->assertSame([$admin->id, $admin->id, $admin->id], $logs->pluck('user_id')->all());
        $this->assertSame(10000, $logs[0]->new_values['amount']);
        $this->assertSame(10000, $logs[1]->old_values['amount']);
        $this->assertSame(20000, $logs[1]->new_values['amount']);
        $this->assertSame(20000, $logs[2]->old_values['amount']);
    }

    public function test_failed_audit_cancels_create_update_and_delete_of_a_schedule(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'sanctum')->withoutExceptionHandling();
        $year = AcademicYear::factory()->create();
        $type = FeeType::factory()->create();
        $data = ['academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '6e', 'amount' => 10000];
        $schedule = FeeSchedule::query()->create($data);
        $before = AuditLog::query()->count();

        AuditLog::creating(function (AuditLog $log): void {
            if ($log->subject_type === FeeSchedule::class) {
                throw new RuntimeException('audit failure for test');
            }
        });
        try {
            $this->assertAuditFailure(fn () => $this->postJson('/api/v1/fee-schedules', [...$data, 'level' => '5e']));
            $this->assertDatabaseMissing('fee_schedules', ['fee_type_id' => $type->id, 'academic_year_id' => $year->id, 'level' => '5e']);

            $this->assertAuditFailure(fn () => $this->putJson('/api/v1/fee-schedules/'.$schedule->id, [...$data, 'amount' => 20000]));
            $this->assertDatabaseHas('fee_schedules', ['id' => $schedule->id, 'amount' => 10000]);

            $this->assertAuditFailure(fn () => $this->deleteJson('/api/v1/fee-schedules/'.$schedule->id));
            $this->assertDatabaseHas('fee_schedules', ['id' => $schedule->id, 'amount' => 10000]);
            $this->assertSame($before, AuditLog::query()->count());
        } finally {
            AuditLog::getEventDispatcher()->forget('eloquent.creating: '.AuditLog::class);
        }
    }

    private function assertAuditFailure(callable $operation): void
    {
        try {
            $operation();
            $this->fail('The simulated audit failure should be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('audit failure for test', $exception->getMessage());
        }
    }
}
