<?php

namespace Tests\Support;

trait UsesReferenceTestDatabase
{
    protected function assertReferenceTestConnection(): void
    {
        ReferenceTestDatabase::verify();
    }
}
