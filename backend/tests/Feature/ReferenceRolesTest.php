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
        $migration = require database_path('migrations/2026_12_01_200000_create_reference_roles.php');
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

    public function test_reference_role_migration_does_not_assign_legacy_user_roles(): void
    {
        $legacyAdmin = User::factory()->create(['role' => 'admin']);
        $legacyWithoutRole = User::factory()->create(['role' => null]);
        $migration = require database_path('migrations/2026_12_01_200000_create_reference_roles.php');

        $migration->up();

        $this->assertFalse($legacyAdmin->fresh()->hasRole('admin', 'web'));
        $this->assertFalse($legacyWithoutRole->fresh()->hasRole('guardian', 'web'));
        $this->assertSame('admin', DB::table('users')->where('id', $legacyAdmin->id)->value('role'));
        $this->assertNull(DB::table('users')->where('id', $legacyWithoutRole->id)->value('role'));
    }

    public function test_reference_rollback_refuses_even_if_role_tables_are_empty(): void
    {
        $tables = ['role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions'];
        DB::beginTransaction();
        try {
            foreach ($tables as $table) {
                DB::table($table)->delete();
            }
            $migration = require database_path('migrations/2026_12_01_200000_create_reference_roles.php');
            try {
                $migration->down();
                $this->fail('An empty snapshot must not allow a concurrent assignment to be erased.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Retour automatique refuse', $exception->getMessage());
            }
            foreach ($tables as $table) {
                $this->assertTrue(Schema::hasTable($table));
            }
        } finally {
            DB::rollBack();
        }
    }

    public function test_reference_migration_does_not_install_a_second_permission_schema(): void
    {
        $this->assertTrue(Schema::hasTable('roles'));
        $this->assertTrue(Schema::hasTable('model_has_roles'));
        $this->assertFalse(file_exists(database_path('migrations/2026_11_25_142303_create_permission_tables.php')));
        $this->assertTrue(file_exists(database_path('migrations/2026_12_01_180741_create_permission_tables.php')));
        $this->assertTrue(file_exists(database_path('migrations/2026_12_01_190000_sync_users_role_to_spatie.php')));
    }

    private function api(string $method, ?string $token)
    {
        Auth::forgetGuards();
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $this->json($method, '/api/v1/_reference-role-test', [], $headers);
    }
}
