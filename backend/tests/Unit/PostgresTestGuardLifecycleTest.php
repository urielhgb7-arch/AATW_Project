<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PostgresTestGuardLifecycleTest extends TestCase
{
    use RefreshDatabase {
        migrateFreshUsing as private defaultMigrateFreshUsing;
    }

    protected $connectionsToTransact = [null];

    private ?string $migrationConnectionForProbe = null;

    protected function migrateFreshUsing()
    {
        $options = $this->defaultMigrateFreshUsing();
        if ($this->migrationConnectionForProbe !== null) {
            $options['--database'] = $this->migrationConnectionForProbe;
        }

        return $options;
    }

    public function test_a_non_test_secondary_connection_is_rejected_before_traits_run(): void
    {
        $this->configureUnsafeProbeConnection();
        $this->connectionsToTransact = ['unsafe_guard_probe'];

        try {
            $this->setUpTraits();
            $this->fail('An unsafe transaction connection was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('dedicated PostgreSQL database', $exception->getMessage());
        } finally {
            // RefreshDatabase uses this list again during test teardown.
            $this->connectionsToTransact = [null];
        }
    }

    public function test_a_non_test_explicit_migration_connection_is_rejected_before_traits_run(): void
    {
        $this->configureUnsafeProbeConnection();
        $this->migrationConnectionForProbe = 'unsafe_guard_probe';

        try {
            $this->setUpTraits();
            $this->fail('An unsafe migration connection was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('dedicated PostgreSQL database', $exception->getMessage());
        } finally {
            $this->migrationConnectionForProbe = null;
        }
    }

    private function configureUnsafeProbeConnection(): void
    {
        $connection = config('database.connections.pgsql');
        $connection['database'] = 'scolarite';
        $connection['host'] = '/nonexistent-us02-test-guard-socket';
        $connection['url'] = null;
        config(['database.connections.unsafe_guard_probe' => $connection]);
    }
}
