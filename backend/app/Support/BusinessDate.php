<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Calendar date for financial rules, independent of the application's timezone. */
final class BusinessDate
{
    public const TIMEZONE = 'Africa/Porto-Novo';

    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }
}
