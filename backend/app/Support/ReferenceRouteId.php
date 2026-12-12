<?php

namespace App\Support;

final class ReferenceRouteId
{
    /** Match non-negative PostgreSQL BIGINT identifiers without overflowing during model binding. */
    public static function pattern(): string
    {
        $maximum = '9223372036854775807';
        $parts = ['0', '[1-9][0-9]{0,17}'];
        $length = strlen($maximum);

        foreach (str_split($maximum) as $position => $digit) {
            $minimum = $position === 0 ? 1 : 0;
            $maximumBelow = (int) $digit - 1;
            if ($maximumBelow < $minimum) {
                continue;
            }
            $choice = $maximumBelow === $minimum ? (string) $minimum : '['.$minimum.'-'.$maximumBelow.']';
            $remaining = $length - $position - 1;
            $parts[] = substr($maximum, 0, $position).$choice.($remaining > 0 ? '[0-9]{'.$remaining.'}' : '');
        }
        $parts[] = $maximum;

        return '(?:'.implode('|', $parts).')';
    }
}
