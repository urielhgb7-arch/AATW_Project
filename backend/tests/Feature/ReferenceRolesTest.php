<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireReferenceRole;
use App\Models\AcademicYear;
use App\Models\User;
use App\Services\References\LegacyRoleImporter;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Relations\Relation;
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

    public function test_import_is_preview_only_by_default_explicit_idempotent_and_preserves_null(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $accountant = User::factory()->create(['role' => 'accountant']);
        $none = User::factory()->create(['role' => null]);
        $importer = app(LegacyRoleImporter::class);

        $preview = $importer->run();
        $this->assertSame(2, $preview['pending']);
        $this->assertSame(0, $preview['applied']);
        $this->assertSame(0, DB::table('model_has_roles')->count());
        $applied = $importer->run(true);
        $this->assertSame(2, $applied['applied']);
        $this->assertTrue($admin->fresh()->hasRole('admin', 'web'));
        $this->assertTrue($accountant->fresh()->hasRole('accountant', 'web'));
        $this->assertCount(0, $none->fresh()->roles);
        $again = $importer->run(true);
        $this->assertSame(2, $again['already']);
        $this->assertSame(0, $again['applied']);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
    }

    public function test_import_conflicts_with_existing_assignments_or_permissions_are_atomic(): void
    {
        $pending = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'guardian']);
        $other->assignRole('secretary');
        $result = app(LegacyRoleImporter::class)->run(true);
        $this->assertSame(1, $result['conflicts']);
        $this->assertSame([['user_id' => $other->id, 'reason' => 'roles_ou_guard_existants']], $result['issues']);
        $this->artisan('reference:import-legacy-roles', ['--details' => true])
            ->expectsOutput('Utilisateur #'.$other->id.' : roles_ou_guard_existants')->assertExitCode(1);
        $this->assertSame(1, $result['pending']);
        $this->assertSame(0, $result['applied']);
        $this->assertCount(0, $pending->fresh()->roles);
        $this->assertTrue($other->fresh()->hasRole('secretary', 'web'));

        $other->removeRole('secretary');
        $other->givePermissionTo(Permission::findOrCreate('custom', 'web'));
        $result = app(LegacyRoleImporter::class)->run(true);
        $this->assertSame(1, $result['conflicts']);
        $this->assertSame(0, $result['applied']);
        $this->assertCount(0, $pending->fresh()->roles);
        $this->artisan('reference:import-legacy-roles', ['--apply' => true])->assertExitCode(1);

        // Even an already-matching role plus a direct permission requires review.
        $other->assignRole('guardian');
        $result = app(LegacyRoleImporter::class)->run(true);
        $this->assertSame(1, $result['conflicts']);
        $this->assertSame(0, $result['applied']);
        $this->assertCount(0, $pending->fresh()->roles);
    }

    public function test_import_does_not_override_wrong_guard_multiple_roles_or_a_morph_alias(): void
    {
        $pending = User::factory()->create(['role' => 'secretary']);
        $conflict = User::factory()->create(['role' => 'admin']);
        $wrong = Role::create(['name' => 'admin', 'guard_name' => 'api']);
        DB::table('model_has_roles')->insert(['role_id' => $wrong->id, 'model_type' => User::class, 'model_id' => $conflict->id]);
        $result = app(LegacyRoleImporter::class)->run(true);
        $this->assertSame(1, $result['conflicts']);
        $this->assertSame(0, $result['applied']);
        $this->assertCount(0, $pending->fresh()->roles);

        DB::table('model_has_roles')->where('model_id', $conflict->id)->delete();
        $conflict->unsetRelation('roles')->assignRole('admin', 'guardian');
        $result = app(LegacyRoleImporter::class)->run(true);
        $this->assertSame(1, $result['conflicts']);
        $this->assertSame(0, $result['applied']);
        $this->assertCount(0, $pending->fresh()->roles);

        $previousMap = Relation::morphMap();
        try {
            Relation::morphMap(['current-user' => User::class, 'older-user' => User::class], false);
            DB::table('model_has_roles')->where('model_id', $conflict->id)->delete();
            DB::table('model_has_roles')->insert([
                'role_id' => Role::findByName('admin', 'web')->id,
                'model_type' => 'older-user',
                'model_id' => $conflict->id,
            ]);
            $result = app(LegacyRoleImporter::class)->run(true);
            $this->assertSame(1, $result['conflicts']);
            $this->assertSame(0, $result['applied']);
        } finally {
            Relation::morphMap($previousMap, false);
        }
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

    private function api(string $method, ?string $token)
    {
        Auth::forgetGuards();
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $this->json($method, '/api/v1/_reference-role-test', [], $headers);
    }
}
