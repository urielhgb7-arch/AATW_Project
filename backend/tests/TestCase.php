<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\PostgresTestGuard;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        $uses = $this->traitsUsedByTest ?? class_uses_recursive(static::class);
        $migrates = isset($uses[RefreshDatabase::class]) || isset($uses[DatabaseMigrations::class]) || isset($uses[DatabaseTruncation::class]);
        $transacts = isset($uses[RefreshDatabase::class]) || isset($uses[DatabaseTransactions::class]);

        if ($migrates || $transacts) {
            // Laravel's traits may migrate the default database, transact on named
            // connections, or truncate named connections before a test starts.
            $names = [null];
            if ($transacts) {
                $names = array_merge($names, $this->connectionsToTransact());
            }
            if (isset($uses[DatabaseTruncation::class])) {
                $names = array_merge($names, $this->connectionsToTruncate());
            }
            if ($migrates) {
                $options = $this->migrateFreshUsing();
                if (! empty($options['--database'])) {
                    $names[] = $options['--database'];
                }
            }

            foreach (array_unique($names, SORT_REGULAR) as $name) {
                $connection = $this->app['db']->connection($name);
                PostgresTestGuard::ensureDedicatedDatabase(
                    $this->app->environment(),
                    $connection->getDriverName(),
                    $connection->getDatabaseName(),
                );
            }
        }

        return parent::setUpTraits();
    }
}
