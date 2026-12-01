<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireReferenceRole;
use App\Models\AcademicYear;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

class ReferenceRolesTest extends TestCase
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

        // Temporary test routes exercise the very same Sanctum and strict role middleware.
        Route::middleware(['api', 'auth:sanctum', RequireReferenceRole::class])->group(function () {
            Route::get('/api/v1/_reference-role-test', function () {
                Gate::authorize('viewAny', AcademicYear::class);

                return response()->json(['ok' => true]);
            });
            Route::post('/api/v1/_reference-role-test', function () {
                Gate::authorize('create', AcademicYear::class);

                return response()->json(['ok' => true]);
            });
        });
    }

    public function test_role_migration_and_seeder_are_idempotent_and_sanctum_remains_available(): void
    {
        $this->assertTrue(Schema::hasTable('roles'));
        $this->assertTrue(Schema::hasTable('personal_access_tokens'));
        $this->assertTrue(Schema::hasColumn('users', 'role'));
        $this->assertSame(['accountant', 'admin', 'guardian', 'secretary'], Role::where('guard_name', 'web')->orderBy('name')->pluck('name')->all());
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->assertSame(4, Role::where('guard_name', 'web')->count());
        $this->assertTrue(method_exists(User::class, 'createToken'));
        $this->assertTrue(method_exists(User::class, 'assignRole'));
    }

    public function test_real_bearer_tokens_enforce_role_matrix_and_ignore_legacy_role(): void
    {
        $this->api('GET', null)->assertUnauthorized();
        $this->api('GET', 'bad-token')->assertUnauthorized();
        $this->api('POST', null)->assertUnauthorized();
        foreach (['admin', 'accountant', 'secretary', 'guardian', null] as $role) {
            $user = User::factory()->create(['role' => 'admin']);
            if ($role !== null) {
                $user->assignRole($role);
            }
            $token = $user->createToken('role-test')->plainTextToken;
            $this->api('GET', $token)->assertStatus(in_array($role, ['admin', 'accountant', 'secretary'], true) ? 200 : 403);
            $this->api('POST', $token)->assertStatus($role === 'admin' ? 200 : 403);
        }

        $user = User::factory()->create(['role' => null]);
        $user->assignRole('guardian', 'admin');
        $this->api('POST', $user->createToken('multi-role')->plainTextToken)->assertOk();
    }

    public function test_generic_permissions_and_a_role_from_another_guard_cannot_bypass_the_matrix(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole('guardian');
        foreach (['viewAny', 'create'] as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        $wrongGuardAdmin = Role::create(['name' => 'admin', 'guard_name' => 'api']);
        DB::table('model_has_roles')->insert(['role_id' => $wrongGuardAdmin->id, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
        $token = $user->fresh()->createToken('wrong-guard')->plainTextToken;

        // Gate::before would otherwise grant these generic permission names.
        $this->assertTrue(Gate::forUser($user->fresh())->allows('viewAny', AcademicYear::class));
        $this->assertTrue(Gate::forUser($user->fresh())->allows('create', AcademicYear::class));
        $this->api('GET', $token)->assertForbidden();
        $this->api('POST', $token)->assertForbidden();
    }

    public function test_role_migration_is_idempotent_and_refuses_destructive_rollback(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole('admin');
        $migration = require database_path('migrations/2026_12_01_000003_create_reference_roles.php');
        $migration->up();
        $this->assertSame(4, Role::where('guard_name', 'web')->count());
        $this->assertTrue($user->fresh()->hasRole('admin', 'web'));

        try {
            $migration->down();
            $this->fail('Rollback must refuse to remove roles that could be in use.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Retour automatique refuse', $exception->getMessage());
        }
        $this->assertTrue($user->fresh()->hasRole('admin', 'web'));
    }

    public function test_direct_spatie_rollback_refuses_to_remove_roles_or_permissions(): void
    {
        $user = User::factory()->create(['role' => null]);
        $user->assignRole('guardian');
        $permission = Permission::findOrCreate('reference-rollback-test', 'web');
        $user->givePermissionTo($permission);
        Role::findByName('guardian', 'web')->givePermissionTo($permission);
        $migration = require database_path('migrations/2026_11_25_142303_create_permission_tables.php');

        try {
            $migration->down();
            $this->fail('Un retour direct ne doit pas supprimer les affectations.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Retour Spatie refuse', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('model_has_roles'));
        $this->assertTrue(Schema::hasTable('model_has_permissions'));
        $this->assertTrue(Schema::hasTable('role_has_permissions'));
        $this->assertTrue($user->fresh()->hasRole('guardian', 'web'));
        $this->assertTrue($user->fresh()->hasDirectPermission('reference-rollback-test'));
        $this->assertTrue(Role::findByName('guardian', 'web')->hasPermissionTo('reference-rollback-test'));
    }

    public function test_direct_spatie_rollback_drops_only_empty_tables(): void
    {
        $tables = ['role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions'];
        DB::beginTransaction();
        try {
            foreach ($tables as $table) {
                DB::table($table)->delete();
            }
            $migration = require database_path('migrations/2026_11_25_142303_create_permission_tables.php');
            $migration->down();
            foreach ($tables as $table) {
                $this->assertFalse(Schema::hasTable($table));
            }
        } finally {
            DB::rollBack();
        }
        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_direct_spatie_rollback_refuses_an_incomplete_schema(): void
    {
        DB::beginTransaction();
        try {
            Schema::drop('role_has_permissions');
            $migration = require database_path('migrations/2026_11_25_142303_create_permission_tables.php');
            try {
                $migration->down();
                $this->fail('Un schema incomplet doit arreter le retour sans autres suppressions.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Tables Spatie incompletes', $exception->getMessage());
            }
            $this->assertTrue(Schema::hasTable('roles'));
            $this->assertTrue(Schema::hasTable('model_has_roles'));
        } finally {
            DB::rollBack();
        }
        $this->assertTrue(Schema::hasTable('role_has_permissions'));
    }

    private function api(string $method, ?string $token)
    {
        Auth::forgetGuards();
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $this->json($method, '/api/v1/_reference-role-test', [], $headers);
    }
}
