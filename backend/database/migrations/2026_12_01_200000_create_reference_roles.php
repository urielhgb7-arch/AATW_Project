<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $names = config('permission.table_names');
        if (config('permission.teams') || ($names['roles'] ?? null) !== 'roles') {
            throw new RuntimeException('La configuration des roles doit etre rapprochee avant la migration US-12.');
        }

        foreach (['admin', 'accountant', 'secretary', 'guardian'] as $name) {
            DB::table($names['roles'])->insertOrIgnore([
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app('cache')->store(config('permission.cache.store') !== 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        // Do not let an ordinary rollback continue to US-04's table-drop migration.
        // Even empty tables can receive an assignment after an emptiness check.
        throw new RuntimeException('Retour automatique refuse : examiner et conserver les roles et permissions existants.');
    }
};
