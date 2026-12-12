<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** A name ending in _test is not proof that a database is disposable. */
final class DisposablePostgres
{
    public static function verify(): void
    {
        $connection = DB::connection();
        $expectedDatabase = getenv('US23_TEST_DATABASE');
        $expectedCluster = getenv('US23_TEST_CLUSTER_ID');

        if (! app()->environment('testing') || $connection->getDriverName() !== 'pgsql'
            || getenv('US23_TEST_DISPOSABLE') !== 'I_CONFIRMED'
            || ! is_string($expectedDatabase) || $expectedDatabase === ''
            || ! is_string($expectedCluster) || ! ctype_digit($expectedCluster)) {
            throw new RuntimeException('Tests US-23: confirmer une base PostgreSQL réellement jetable et renseigner son nom et son identifiant de cluster avant tout migrate:fresh.');
        }

        $actual = $connection->selectOne(
            'SELECT current_database() AS database, system_identifier::text AS cluster FROM pg_control_system()'
        );

        if ($actual->database !== $expectedDatabase || $actual->cluster !== $expectedCluster
            || $connection->getDatabaseName() !== $expectedDatabase) {
            throw new RuntimeException('Tests US-23: la connexion PostgreSQL effective ne correspond pas au cluster et à la base jetables confirmés.');
        }
    }
}
