<?php

namespace App\Support;

/** A JSON number token preserved as text, not a string supplied by an API client. */
final readonly class ExactJsonNumber
{
    public const MAX_TOKEN_LENGTH = 65536;

    public function __construct(public string $token) {}
}
