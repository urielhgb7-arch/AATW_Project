<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use InvalidArgumentException;
use JsonException;

final class Percentage
{
    // Trailing zeroes do not change the value; meaningful precision is limited to 0.01.
    public const MAX_SCALE = 2;

    public const MAX_TOKEN_LENGTH = ExactJsonNumber::MAX_TOKEN_LENGTH;

    /** Canonical decimal text, without rounding a JSON number or accepting a JSON string. */
    public static function normalize(mixed $value): string
    {
        if ($value instanceof ExactJsonNumber) {
            $token = $value->token;
        } elseif (is_int($value)) {
            $token = (string) $value;
        } elseif (is_float($value) && is_finite($value)) {
            $previous = ini_get('serialize_precision');
            if ($previous === false || ini_set('serialize_precision', '-1') === false) {
                throw new InvalidArgumentException('Impossible de verifier le pourcentage.');
            }
            try {
                $token = json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new InvalidArgumentException('Pourcentage invalide.', previous: $exception);
            } finally {
                ini_set('serialize_precision', $previous);
            }
        } else {
            throw new InvalidArgumentException('Le pourcentage doit etre un nombre JSON.');
        }

        if (strlen($token) > self::MAX_TOKEN_LENGTH
            || ! preg_match('/^(-?)(0|[1-9][0-9]*)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]+))?$/D', $token, $matches)
            || $matches[1] === '-') {
            throw new InvalidArgumentException('Pourcentage invalide ou trop long.');
        }

        $fraction = $matches[3] ?? '';
        $exponentText = $matches[4] ?? '0';
        $exponentDigits = ltrim(ltrim($exponentText, '+-'), '0');
        if (strlen($exponentDigits) > 5 || abs((int) $exponentText) > self::MAX_TOKEN_LENGTH) {
            throw new InvalidArgumentException('Exposant du pourcentage hors limites techniques.');
        }
        $exponent = (int) $exponentText;
        $digits = ltrim($matches[2].$fraction, '0');
        if ($digits === '') {
            throw new InvalidArgumentException('Le pourcentage doit etre strictement positif.');
        }

        $scale = strlen($fraction) - $exponent;
        if ($scale > 0) {
            $trailing = strlen($digits) - strlen(rtrim($digits, '0'));
            $remove = min($scale, $trailing);
            if ($remove > 0) {
                $digits = substr($digits, 0, -$remove);
                $scale -= $remove;
            }
        }
        if ($scale > self::MAX_SCALE) {
            throw new InvalidArgumentException('Le pourcentage doit etre un multiple exact de 0,01.');
        }
        if ($scale < 0) {
            if (strlen($digits) - $scale > 3) {
                throw new InvalidArgumentException('Le pourcentage ne doit pas depasser 100.');
            }
            $digits .= str_repeat('0', -$scale);
            $scale = 0;
        }
        if (strlen($digits) - $scale > 3) {
            throw new InvalidArgumentException('Le pourcentage ne doit pas depasser 100.');
        }

        if ($scale === 0) {
            $decimal = $digits;
        } elseif (strlen($digits) <= $scale) {
            $decimal = '0.'.str_repeat('0', $scale - strlen($digits)).$digits;
        } else {
            $position = strlen($digits) - $scale;
            $decimal = substr($digits, 0, $position).'.'.substr($digits, $position);
        }
        if (BigDecimal::of($decimal)->isGreaterThan('100')) {
            throw new InvalidArgumentException('Le pourcentage ne doit pas depasser 100.');
        }

        return $decimal;
    }
}
