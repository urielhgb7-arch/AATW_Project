<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\PostgresTestGuard;
use Tests\TestCase;

class PostgresTestGuardTest extends TestCase
{
    #[DataProvider('safeConfigurationProvider')]
    public function test_accepts_dedicated_postgresql_test_configuration(string $environment, string $driver, string $database): void
    {
        PostgresTestGuard::ensureDedicatedDatabase($environment, $driver, $database);

        $this->assertTrue(true);
    }

    public static function safeConfigurationProvider(): array
    {
        return [
            'project database' => ['testing', 'pgsql', 'scolarite_test'],
            'test prefix' => ['testing', 'pgsql', 'test_us02'],
            'testing suffix' => ['testing', 'pgsql', 'scolarite_testing'],
        ];
    }

    #[DataProvider('unsafeConfigurationProvider')]
    public function test_rejects_unsafe_configuration(string $environment, string $driver, ?string $database): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('dedicated PostgreSQL database');

        PostgresTestGuard::ensureDedicatedDatabase($environment, $driver, $database);
    }

    public static function unsafeConfigurationProvider(): array
    {
        return [
            'wrong environment' => ['production', 'pgsql', 'scolarite_test'],
            'sqlite' => ['testing', 'sqlite', 'test_scolarite'],
            'mysql' => ['testing', 'mysql', 'scolarite_test'],
            'development database' => ['testing', 'pgsql', 'scolarite'],
            'empty database' => ['testing', 'pgsql', ''],
            'missing database' => ['testing', 'pgsql', null],
            'misleading name' => ['testing', 'pgsql', 'mytestdatabase'],
        ];
    }

    public function test_effective_test_connection_is_the_configured_postgresql_database(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        PostgresTestGuard::ensureDedicatedDatabase(app()->environment(), $connection->getDriverName(), $database);

        $this->assertSame($database, $connection->scalar('SELECT current_database()'));
    }
}
