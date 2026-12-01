<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

trait UsesReferenceTestDatabase
{
    protected function assertReferenceTestConnection(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        if (getenv('US12_DISPOSABLE_TEST_DATABASE') !== 'yes'
            || ! app()->environment('testing') || app()->configurationIsCached()
            || $connection->getDriverName() !== 'pgsql'
            || ! preg_match('/(^test(_|$)|_test(ing)?$)/i', $database)
            || DB::scalar('SELECT current_database()') !== $database) {
            throw new RuntimeException('US-12 tests require US12_DISPOSABLE_TEST_DATABASE=yes, testing mode, no configuration cache, and a verified disposable PostgreSQL database.');
        }

        // A matching name is only a last-resort guard, not proof that a database is disposable.
        // The caller must verify the actual server and explicitly create an empty test database.
    }
}
