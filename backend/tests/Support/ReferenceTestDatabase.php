<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Test-only checks do not prove a PostgreSQL server is disposable. */
final class ReferenceTestDatabase
{
    public static function verify(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        if (! app()->environment('testing') || app()->configurationIsCached()
            || $connection->getDriverName() !== 'pgsql' || ! is_string($database)
            || ! preg_match('/(^test(_|$)|_test(ing)?$)/i', $database)
            || $connection->scalar('SELECT current_database()') !== $database) {
            throw new RuntimeException('Tests US-12: verifier une base PostgreSQL de test jetable, avec environnement testing et sans cache de configuration.');
        }

        // Reuse the existing US-23 CI identification rather than changing the
        // shared workflow. The operator must independently verify the server.
        DisposablePostgres::verify();
    }
}
