<?php

namespace Tests\Unit;

use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BusinessDateTest extends TestCase
{
    #[DataProvider('dateAtBoundary')]
    public function test_benin_business_date_is_independent_of_php_timezone(string $instant, string $expected): void
    {
        $previousTimezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Honolulu');
            CarbonImmutable::setTestNow($instant);
            $this->assertSame($expected, BusinessDate::today());
        } finally {
            CarbonImmutable::setTestNow();
            date_default_timezone_set($previousTimezone);
        }
    }

    public static function dateAtBoundary(): array
    {
        return [
            'before Benin midnight' => ['2026-01-01 22:59:59 UTC', '2026-01-01'],
            'at Benin midnight' => ['2026-01-01 23:00:00 UTC', '2026-01-02'],
        ];
    }
}
