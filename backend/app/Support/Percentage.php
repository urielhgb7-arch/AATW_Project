<?php

namespace App\Support;

use InvalidArgumentException;
use JsonException;

final class Percentage
{
    /** Convert a decoded JSON number to hundredths of one percent, without rounding. */
    public static function basisPoints(mixed $value): int
    {
        if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value) || $value <= 0 || $value > 100) {
            throw new InvalidArgumentException('Le pourcentage doit etre un nombre entre 0 exclu et 100 inclus.');
        }

        // PHP has already decoded JSON numbers. Use the shortest round-trip representation,
        // so 33.330 and 33.33 have the same value without accepting 33.333 by rounding.
        $previous = ini_get('serialize_precision');
        if ($previous === false || ini_set('serialize_precision', '-1') === false) {
            throw new InvalidArgumentException('Impossible de verifier la precision du pourcentage.');
        }

        try {
            $number = json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Pourcentage invalide.', previous: $exception);
        } finally {
            ini_set('serialize_precision', $previous);
        }

        if (! preg_match('/^(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', $number, $matches)) {
            throw new InvalidArgumentException('Pourcentage invalide.');
        }

        $fraction = $matches[2] ?? '';
        $exponent = isset($matches[3]) ? (int) $matches[3] : 0;
        $digits = ltrim($matches[1].$fraction, '0');
        $shift = $exponent - strlen($fraction) + 2;

        if ($digits === '') {
            throw new InvalidArgumentException('Le pourcentage doit etre positif.');
        }

        if ($shift >= 0) {
            if ($shift > 5 || strlen($digits) + $shift > 5) {
                throw new InvalidArgumentException('Pourcentage hors limites.');
            }
            $points = (int) ($digits.str_repeat('0', $shift));
        } else {
            $places = -$shift;
            if ($places > strlen($digits) || substr($digits, -$places) !== str_repeat('0', $places)) {
                throw new InvalidArgumentException('Le pourcentage ne doit pas depasser deux decimales.');
            }
            $points = (int) substr($digits, 0, strlen($digits) - $places);
        }

        if ($points < 1 || $points > 10000) {
            throw new InvalidArgumentException('Le pourcentage doit etre compris entre 0,01 et 100.');
        }

        return $points;
    }

    public static function decimal(int $basisPoints): string
    {
        return sprintf('%d.%02d', intdiv($basisPoints, 100), $basisPoints % 100);
    }
}
