<?php

namespace Tests\Unit;

use App\Support\Percentage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PercentageTest extends TestCase
{
    #[DataProvider('validValues')]
    public function test_valid_percentages_are_exact_basis_points(int|float $value, int $expected): void
    {
        $this->assertSame($expected, Percentage::basisPoints($value));
    }

    public static function validValues(): array
    {
        return [
            [33.330, 3333], [33.34, 3334], [100, 10000], [0.01, 1], [1e-2, 1], [99.99, 9999],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_or_overprecise_percentages_are_rejected(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        Percentage::basisPoints($value);
    }

    public static function invalidValues(): array
    {
        return [
            [0], [-1], [100.01], [33.333], [0.001], ['33.33'], [true], [null], [INF], [NAN],
        ];
    }
}
