<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('model_has_roles')) {
            return;
        }

        foreach (['admin', 'accountant', 'secretary', 'guardian'] as $roleName) {
            DB::table('roles')->updateOrInsert(
                ['name' => $roleName, 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        $rolesByName = DB::table('roles')
            ->where('guard_name', 'web')
            ->pluck('id', 'name');

        $validRoles = ['admin', 'accountant', 'secretary', 'guardian'];

        DB::table('users')
            ->select(['id', 'role'])
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($rolesByName, $validRoles): void {
                foreach ($users as $user) {
                    $roleName = is_string($user->role) && in_array($user->role, $validRoles, true)
                        ? $user->role
                        : 'guardian';

                    $roleId = $rolesByName[$roleName] ?? null;

                    if ($roleId === null) {
                        continue;
                    }

                    DB::table('model_has_roles')->updateOrInsert(
                        [
                            'role_id' => $roleId,
                            'model_type' => User::class,
                            'model_id' => $user->id,
                        ],
                        []
                    );
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('model_has_roles')) {
            return;
        }

        $rolesById = DB::table('roles')
            ->where('guard_name', 'web')
            ->pluck('name', 'id');

        DB::table('users')
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($rolesById): void {
                foreach ($users as $user) {
                    $roleId = DB::table('model_has_roles')
                        ->where('model_type', User::class)
                        ->where('model_id', $user->id)
                        ->value('role_id');

                    $roleName = $roleId !== null ? ($rolesById[$roleId] ?? null) : null;

                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['role' => $roleName]);
                }
            });
    }
};
