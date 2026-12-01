<?php

namespace App\Support;

use JsonException;
use RuntimeException;

/** Encode preserved numeric values as JSON numbers, never as rounded floats or quoted strings. */
final class ExactJsonEncoder
{
    /** @throws JsonException */
    public static function encode(array $data): string
    {
        $prefix = '__us12_number_'.bin2hex(random_bytes(16)).'_';
        $numbers = [];
        $prepare = function (mixed $value) use (&$prepare, &$numbers, $prefix): mixed {
            if ($value instanceof ExactJsonNumber) {
                $marker = $prefix.count($numbers).'__';
                $numbers[$marker] = Percentage::normalize($value);

                return $marker;
            }
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    $value[$key] = $prepare($item);
                }
            }

            return $value;
        };
        $json = json_encode($prepare($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $seen = [];
        $pattern = '/"'.preg_quote($prefix, '/').'[0-9]+__"/';
        $json = preg_replace_callback($pattern, function (array $match) use ($numbers, &$seen): string {
            $marker = substr($match[0], 1, -1);
            if (! isset($numbers[$marker]) || isset($seen[$marker])) {
                throw new RuntimeException('Collision lors de l’encodage numerique JSON.');
            }
            $seen[$marker] = true;

            return $numbers[$marker];
        }, $json);
        if ($json === null || count($seen) !== count($numbers)) {
            throw new RuntimeException('Encodage numerique JSON incomplet.');
        }

        return $json;
    }
}
