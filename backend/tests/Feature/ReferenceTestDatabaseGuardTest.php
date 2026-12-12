<?php

namespace Tests\Feature;

use RuntimeException;
use Tests\Support\ReferenceTestDatabase;
use Tests\TestCase;

/** Verifies the test guard only; it never migrates or truncates a database. */
class ReferenceTestDatabaseGuardTest extends TestCase
{
    public function test_us12_guard_accepts_the_confirmed_us23_test_connection(): void
    {
        ReferenceTestDatabase::verify();
        $this->assertTrue(true);
    }

    public function test_legacy_us12_confirmation_cannot_replace_us23_confirmation(): void
    {
        $this->assertRefusedWith('US23_TEST_DISPOSABLE', 'no', true);
    }

    public function test_us12_guard_refuses_a_different_cluster(): void
    {
        $actual = (string) getenv('US23_TEST_CLUSTER_ID');
        $this->assertRefusedWith('US23_TEST_CLUSTER_ID', $actual === '1' ? '2' : '1');
    }

    public function test_us12_guard_refuses_a_different_database(): void
    {
        $this->assertRefusedWith('US23_TEST_DATABASE', 'another_database');
    }

    private function assertRefusedWith(string $key, string $value, bool $legacyFlag = false): void
    {
        $previous = getenv($key);
        $previousLegacy = getenv('US12_DISPOSABLE_TEST_DATABASE');
        putenv($key.'='.$value);
        if ($legacyFlag) {
            putenv('US12_DISPOSABLE_TEST_DATABASE=yes');
        }
        try {
            try {
                ReferenceTestDatabase::verify();
                $this->fail('La garde devait refuser cette configuration.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('Tests US-23', $exception->getMessage());
            }
        } finally {
            putenv($previous === false ? $key : $key.'='.$previous);
            putenv($previousLegacy === false ? 'US12_DISPOSABLE_TEST_DATABASE' : 'US12_DISPOSABLE_TEST_DATABASE='.$previousLegacy);
        }
    }
}
