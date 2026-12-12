<?php

namespace App\Support;

final class ExactJsonInteger
{
    /** Return an exact PHP integer, or null for fractional, oversized or invalid tokens. */
    public static function normalize(ExactJsonNumber $number): ?int
    {
        $token = $number->token;
        if (strlen($token) > ExactJsonNumber::MAX_TOKEN_LENGTH
            || ! preg_match('/^(-?)(0|[1-9][0-9]*)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]+))?$/D', $token, $matches)) {
            return null;
        }

        $fraction = $matches[3] ?? '';
        $digits = ltrim($matches[2].$fraction, '0');
        if ($digits === '') {
            return 0;
        }

        $exponentText = $matches[4] ?? '0';
        $exponentDigits = ltrim(ltrim($exponentText, '+-'), '0');
        // A long fractional part may still cancel an exponent slightly larger
        // than the token limit and leave a representable integer.
        $maxExponent = ExactJsonNumber::MAX_TOKEN_LENGTH + strlen((string) PHP_INT_MAX);
        if (strlen($exponentDigits) > 5 || abs((int) $exponentText) > $maxExponent) {
            return null;
        }

        $scale = strlen($fraction) - (int) $exponentText;
        if ($scale > 0) {
            $trailing = strlen($digits) - strlen(rtrim($digits, '0'));
            if ($trailing < $scale) {
                return null;
            }
            $digits = substr($digits, 0, -$scale);
        }

        $negative = $matches[1] === '-';
        $limit = $negative ? substr((string) PHP_INT_MIN, 1) : (string) PHP_INT_MAX;
        if ($scale < 0) {
            if (strlen($digits) - $scale > strlen($limit)) {
                return null;
            }
            $digits .= str_repeat('0', -$scale);
        }
        if (strlen($digits) > strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            return null;
        }

        return (int) (($negative ? '-' : '').$digits);
    }
}
