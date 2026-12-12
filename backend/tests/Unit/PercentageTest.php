<?php

namespace Tests\Unit;

use App\Support\ExactJsonEncoder;
use App\Support\ExactJsonNumber;
use App\Support\JsonNumberTokens;
use App\Support\Percentage;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PercentageTest extends TestCase
{
    #[DataProvider('validNumbers')]
    public function test_numeric_tokens_are_normalized_without_rounding(mixed $value, string $expected): void
    {
        $this->assertSame($expected, Percentage::normalize($value));
    }

    public static function validNumbers(): array
    {
        return [
            [new ExactJsonNumber('33.330'), '33.33'],
            [new ExactJsonNumber('33.33'), '33.33'],
            [new ExactJsonNumber('0.0100'), '0.01'],
            [new ExactJsonNumber('1e-2'), '0.01'],
            [new ExactJsonNumber('9.999e1'), '99.99'],
            [new ExactJsonNumber('1E+2'), '100'],
            [new ExactJsonNumber('1000e-1'), '100'],
            [new ExactJsonNumber('1.'.str_repeat('0', 16384)), '1'],
            [50, '50'], [0.5, '0.5'], [0.01, '0.01'],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_invalid_or_overprecise_numbers_are_rejected_without_rounding(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        Percentage::normalize($value);
    }

    public static function invalidNumbers(): array
    {
        return [
            [0], [-1], [100.01], ['33.33'], [true], [null], [INF], [NAN],
            [33.333], [0.001],
            [new ExactJsonNumber('33.333')], [new ExactJsonNumber('0.001')],
            [new ExactJsonNumber('1e-3')], [new ExactJsonNumber('1e-400')],
            [new ExactJsonNumber('33.33000000000000000001')],
            [new ExactJsonNumber('100.0000000000000000001')],
            [new ExactJsonNumber('1e-16384')], [new ExactJsonNumber('1e400')],
            [new ExactJsonNumber('1e99999999999')],
            [new ExactJsonNumber('01')], [new ExactJsonNumber('1;DROP TABLE users')],
            [new ExactJsonNumber('1.'.str_repeat('0', Percentage::MAX_TOKEN_LENGTH))],
        ];
    }

    public function test_json_scanner_distinguishes_numbers_from_strings_and_handles_escapes(): void
    {
        $json = <<<'JSON'
{"level":"x \"percentage\": 12","installments":[{"percentage":33.333333333333333333},{"percentage":"33.333"},{"percentage":1e-400},{"percentage":true}]}
JSON;
        $result = JsonNumberTokens::decode($json);
        $this->assertSame('x "percentage": 12', $result->level);
        $this->assertSame('33.333333333333333333', $result->installments[0]->percentage->token);
        $this->assertSame('33.333', $result->installments[1]->percentage);
        $this->assertSame('1e-400', $result->installments[2]->percentage->token);
        $this->assertTrue($result->installments[3]->percentage);
    }

    public function test_json_scanner_preserves_arrays_and_numeric_key_objects_as_distinct_types(): void
    {
        $result = JsonNumberTokens::decode('{"list":[{"percentage":100}],"object":{"0":{"percentage":100}},"emptyList":[],"emptyObject":{}}');
        $this->assertInstanceOf(\stdClass::class, $result);
        $this->assertIsArray($result->list);
        $this->assertInstanceOf(\stdClass::class, $result->list[0]);
        $this->assertSame('100', $result->list[0]->percentage->token);
        $this->assertInstanceOf(\stdClass::class, $result->object);
        $this->assertSame('100', $result->object->{'0'}->percentage->token);
        $this->assertSame([], $result->emptyList);
        $this->assertInstanceOf(\stdClass::class, $result->emptyObject);
    }

    public function test_invalid_json_is_not_repaired_by_the_scanner(): void
    {
        $this->expectException(JsonException::class);
        JsonNumberTokens::decode('{"percentage":01}');
    }

    public function test_encoder_emits_exact_numbers_but_leaves_other_strings_untouched(): void
    {
        $encoded = ExactJsonEncoder::encode(['level' => '1e2', 'data' => [
            ['percentage' => new ExactJsonNumber('33.330')],
            ['percentage' => new ExactJsonNumber('1e-2')],
        ]]);
        $this->assertSame('{"level":"1e2","data":[{"percentage":33.33},{"percentage":0.01}]}', $encoded);
    }
}
