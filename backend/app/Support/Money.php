<?php

namespace App\Support;

/**
 * Formatage des montants (US-29).
 *
 * Les montants sont stockés en entiers, dans la plus petite unité de la
 * devise (voir la convention du plan de développement). Ce helper ne sert
 * qu'à l'affichage dans les messages envoyés aux parents.
 */
final class Money
{
    public static function format(int $amount, ?string $currency = null): string
    {
        $currency ??= (string) config('app.currency', 'FCFA');

        return number_format($amount, 0, ',', ' ').' '.$currency;
    }
}
