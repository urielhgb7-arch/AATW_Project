<?php

namespace Tests\Unit;

use App\Support\ReferenceRouteId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReferenceRouteIdTest extends TestCase
{
    #[DataProvider('identifiers')]
    public function test_only_representable_postgres_identifiers_are_routable(string $value, bool $valid): void
    {
        $this->assertSame($valid, preg_match('/^'.ReferenceRouteId::pattern().'$/D', $value) === 1);
    }

    public static function identifiers(): array
    {
        return [
            ['0', true], ['1', true], ['99', true], ['999999999999999999', true],
            ['1000000000000000000', true], ['9223372036854775806', true], ['9223372036854775807', true],
            ['9223372036854775808', false], ['9999999999999999999', false], ['10000000000000000000', false],
            ['-1', false], ['1.0', false], ['abc', false], ['01', false], ['', false],
        ];
    }
}
