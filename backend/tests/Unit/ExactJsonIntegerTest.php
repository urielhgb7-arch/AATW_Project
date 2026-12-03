<?php

namespace Tests\Unit;

use App\Support\ExactJsonInteger;
use App\Support\ExactJsonNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExactJsonIntegerTest extends TestCase
{
    #[DataProvider('validNumbers')]
    public function test_numeric_tokens_with_an_exact_integer_value_are_normalized(string $token, int $expected): void
    {
        $this->assertSame($expected, ExactJsonInteger::normalize(new ExactJsonNumber($token)));
    }

    public static function validNumbers(): array
    {
        return [
            ['0', 0], ['-0', 0], ['0.0', 0], ['-0.0', 0],
            ['0e999999999999999999', 0],
            ['1', 1], ['1.0', 1], ['1.000', 1], ['1e0', 1], ['1.0e+0', 1],
            ['12.3e1', 123], ['120e-1', 12], ['1e2', 100], ['-3.000e1', -30],
            ['1e+000000000000', 1],
            ['1.'.str_repeat('0', 16384), 1],
            ['1.'.str_repeat('0', ExactJsonNumber::MAX_TOKEN_LENGTH - 2), 1],
            ['0.'.str_repeat('0', ExactJsonNumber::MAX_TOKEN_LENGTH - 9).'1e65537', 1000000000],
            ['1'.str_repeat('0', 65527).'e-65527', 1],
            [(string) PHP_INT_MAX, PHP_INT_MAX], [(string) PHP_INT_MAX.'.0', PHP_INT_MAX],
            [(string) PHP_INT_MIN, PHP_INT_MIN], [(string) PHP_INT_MIN.'.00', PHP_INT_MIN],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_fractional_oversized_or_invalid_tokens_are_not_rounded(string $token): void
    {
        $this->assertNull(ExactJsonInteger::normalize(new ExactJsonNumber($token)));
    }

    public static function invalidNumbers(): array
    {
        return [
            ['1.5'], ['1e-1'], ['1.00000000000000000001'], ['0.00000000000000000001'],
            ['9223372036854775807.00000000000000000001'],
            [substr((string) PHP_INT_MIN, 1)],
            [(string) PHP_INT_MIN.'0'],
            ['1e99999'], ['1e-99999'], ['1e+999999999999999999'],
            ['01'], ['1.'], ['+1'], ['1;DROP TABLE users'],
            ['1.'.str_repeat('0', ExactJsonNumber::MAX_TOKEN_LENGTH)],
        ];
    }
}
