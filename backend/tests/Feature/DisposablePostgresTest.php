<?php

namespace Tests\Feature;

use RuntimeException;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

/** These checks never migrate; the operator must still verify the server is disposable. */
class DisposablePostgresTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DisposablePostgres::verify();
    }

    public function test_guard_accepts_the_explicitly_confirmed_effective_connection(): void
    {
        DisposablePostgres::verify();
        $this->assertTrue(true);
    }

    public function test_guard_refuses_an_unconfirmed_database(): void
    {
        $this->assertRefusedWith('US23_TEST_DISPOSABLE', 'no');
    }

    public function test_guard_refuses_a_different_database(): void
    {
        $this->assertRefusedWith('US23_TEST_DATABASE', 'another_database');
    }

    public function test_guard_refuses_a_different_cluster(): void
    {
        $actual = (string) getenv('US23_TEST_CLUSTER_ID');
        $different = $actual === '1' ? '2' : '1';
        $this->assertRefusedWith('US23_TEST_CLUSTER_ID', $different);
    }

    private function assertRefusedWith(string $key, string $value): void
    {
        $previous = getenv($key);
        putenv($key.'='.$value);
        try {
            try {
                DisposablePostgres::verify();
                $this->fail('La garde devait refuser cette configuration.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('Tests US-23', $exception->getMessage());
            }
        } finally {
            putenv($previous === false ? $key : $key.'='.$previous);
        }
    }
}
