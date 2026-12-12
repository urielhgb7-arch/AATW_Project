<?php

namespace Tests\Support;

use RuntimeException;

final class PostgresTestGuard
{
    public static function ensureDedicatedDatabase(string $environment, string $driver, ?string $database): void
    {
        if ($environment !== 'testing' || $driver !== 'pgsql' || ! is_string($database) || ! preg_match('/(^test(_|$)|_test(ing)?$)/i', $database)) {
            throw new RuntimeException('Database tests require the testing environment and a dedicated PostgreSQL database named test_* or *_test/*_testing. Verify the host and database are disposable before running tests.');
        }
    }
}
