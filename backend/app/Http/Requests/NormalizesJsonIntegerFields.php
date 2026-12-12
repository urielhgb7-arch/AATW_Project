<?php

namespace App\Http\Requests;

use App\Support\ExactJsonInteger;
use App\Support\ExactJsonNumber;
use App\Support\JsonNumberTokens;
use JsonException;
use stdClass;

trait NormalizesJsonIntegerFields
{
    /** Normalize from JSON tokens rather than a potentially rounded PHP float. */
    protected function normalizeJsonIntegerFields(array $fields, ?stdClass $exact = null): void
    {
        if (! $this->isJson()) {
            return;
        }

        if ($exact === null) {
            try {
                $exact = JsonNumberTokens::decode($this->getContent());
            } catch (JsonException) {
                return;
            }
        }
        if (! ($exact instanceof stdClass)) {
            return;
        }

        $changes = [];
        foreach ($fields as $field) {
            $number = $exact->$field ?? null;
            if ($number instanceof ExactJsonNumber) {
                // Null makes a non-integral or unrepresentable number fail validation.
                $changes[$field] = ExactJsonInteger::normalize($number);
            }
        }
        if ($changes !== []) {
            $this->merge($changes);
        }
    }
}
