<?php

namespace App\Services\References;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

class LegacyRoleImporter
{
    private const ROLES = ['admin', 'accountant', 'secretary', 'guardian'];

    /** @return array{scanned: int, already: int, pending: int, conflicts: int, applied: int, column_missing: bool, issues: array} */
    public function run(bool $apply = false): array
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('La reprise des roles exige PostgreSQL.');
        }

        $tables = config('permission.table_names');
        $columns = config('permission.column_names');
        if (config('permission.teams') || ($tables['roles'] ?? null) !== 'roles'
            || ($tables['model_has_roles'] ?? null) !== 'model_has_roles'
            || ($tables['model_has_permissions'] ?? null) !== 'model_has_permissions'
            || ($columns['model_morph_key'] ?? null) !== 'model_id'
            || ($columns['role_pivot_key'] ?? 'role_id') !== 'role_id') {
            throw new RuntimeException('Configuration Spatie differente : reprise interrompue avant toute modification.');
        }

        if (! Schema::hasColumn('users', 'role')) {
            return ['scanned' => 0, 'already' => 0, 'pending' => 0, 'conflicts' => 0, 'applied' => 0, 'column_missing' => true, 'issues' => []];
        }

        $morph = (new User)->getMorphClass();
        $result = DB::transaction(function () use ($apply, $morph): array {
            if ($apply) {
                // Recheck under locks so a role or user cannot change between the preview and the write.
                DB::statement("SET LOCAL lock_timeout = '5s'");
                DB::statement('LOCK TABLE users, roles, model_has_roles, model_has_permissions IN SHARE ROW EXCLUSIVE MODE');
            }

            $roleIds = DB::table('roles')->where('guard_name', 'web')->whereIn('name', self::ROLES)->pluck('id', 'name')->all();
            if (count($roleIds) !== count(self::ROLES)) {
                throw new RuntimeException('Roles Spatie incomplets : executer les migrations avant la reprise.');
            }

            $aliases = array_keys(Relation::morphMap() ?? [], User::class, true);
            $types = array_values(array_unique([User::class, $morph, ...$aliases]));
            $assigned = DB::table('model_has_roles')->whereIn('model_type', $types)->get(['model_id', 'model_type', 'role_id'])->groupBy('model_id');
            $direct = DB::table('model_has_permissions')->whereIn('model_type', $types)->pluck('model_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
            $insert = [];
            $counts = ['scanned' => 0, 'already' => 0, 'pending' => 0, 'conflicts' => 0, 'applied' => 0, 'column_missing' => false, 'issues' => []];

            DB::table('users')->whereNotNull('role')->orderBy('id')->chunkById(500, function ($users) use (&$counts, &$insert, $assigned, $direct, $roleIds, $morph): void {
                foreach ($users as $user) {
                    $counts['scanned']++;
                    $name = $user->role;
                    $existing = $assigned->get($user->id, collect());
                    if (! is_string($name) || ! array_key_exists($name, $roleIds)) {
                        $counts['conflicts']++;
                        $counts['issues'][] = ['user_id' => $user->id, 'reason' => 'role_ancien_inconnu'];

                        continue;
                    }

                    if (isset($direct[(string) $user->id])) {
                        $counts['conflicts']++;
                        $counts['issues'][] = ['user_id' => $user->id, 'reason' => 'permission_directe'];

                        continue;
                    }

                    if ($existing->count() === 1
                        && $existing->first()->model_type === $morph
                        && (string) $existing->first()->role_id === (string) $roleIds[$name]) {
                        $counts['already']++;

                        continue;
                    }

                    if ($existing->isNotEmpty()) {
                        $counts['conflicts']++;
                        $counts['issues'][] = ['user_id' => $user->id, 'reason' => 'roles_ou_guard_existants'];

                        continue;
                    }

                    $counts['pending']++;
                    $insert[] = ['role_id' => $roleIds[$name], 'model_type' => $morph, 'model_id' => $user->id];
                }
            });

            if ($apply && $counts['conflicts'] === 0) {
                foreach (array_chunk($insert, 500) as $chunk) {
                    DB::table('model_has_roles')->insertOrIgnore($chunk);
                }
                $counts['applied'] = count($insert);
            }

            return $counts;
        });

        if ($apply && $result['applied'] > 0) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $result;
    }
}
