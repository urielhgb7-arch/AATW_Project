<?php

namespace App\Support;

use JsonException;

/** Preserve numeric lexemes and the distinction between JSON objects, arrays and strings. */
final class JsonNumberTokens
{
    /** @throws JsonException */
    public static function decode(string $json): mixed
    {
        $prefix = '__us12_number_'.bin2hex(random_bytes(16)).'_';
        $tokens = [];
        $result = '';
        $length = strlen($json);

        for ($index = 0; $index < $length; $index++) {
            $character = $json[$index];
            if ($character === '"') {
                $start = $index++;
                while ($index < $length) {
                    if ($json[$index] === '\\') {
                        $index += 2;

                        continue;
                    }
                    if ($json[$index] === '"') {
                        break;
                    }
                    $index++;
                }
                $result .= substr($json, $start, $index - $start + 1);

                continue;
            }
            if (($character === '-' || ($character >= '0' && $character <= '9'))
                && preg_match('/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', $json, $match, 0, $index)) {
                $marker = $prefix.count($tokens).'__';
                $tokens[$marker] = new ExactJsonNumber($match[0]);
                $result .= json_encode($marker, JSON_THROW_ON_ERROR);
                $index += strlen($match[0]) - 1;

                continue;
            }
            $result .= $character;
        }

        return self::restore(json_decode($result, false, 512, JSON_THROW_ON_ERROR), $tokens);
    }

    private static function restore(mixed $value, array $tokens): mixed
    {
        if (is_string($value) && isset($tokens[$value])) {
            return $tokens[$value];
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::restore($item, $tokens);
            }
        } elseif ($value instanceof \stdClass) {
            foreach ($value as $key => $item) {
                $value->$key = self::restore($item, $tokens);
            }
        }

        return $value;
    }
}
