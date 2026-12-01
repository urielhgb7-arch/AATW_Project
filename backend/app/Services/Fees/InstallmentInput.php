<?php

namespace App\Services\Fees;

use App\Support\Percentage;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class InstallmentInput
{
    /** Validate the complete plan in linear passes, including calls outside HTTP. */
    public function normalize(array $items): array
    {
        if (! array_is_list($items) || count($items) < 1 || count($items) > 10000) {
            throw ValidationException::withMessages(['installments' => 'Un plan contient de 1 a 10 000 tranches.']);
        }

        $errors = [];
        $normalized = [];
        $ranks = [];
        $total = BigDecimal::zero();
        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                $errors["installments.$index"] = 'La tranche doit etre un objet.';

                continue;
            }
            $rank = $item['rank'] ?? null;
            if (! is_int($rank) || $rank < 1 || $rank > 2147483647) {
                $errors["installments.$index.rank"] = 'Le rang doit etre un entier positif.';
            } elseif (isset($ranks[$rank])) {
                $errors["installments.$index.rank"] = 'Les rangs doivent etre distincts.';
            } else {
                $ranks[$rank] = true;
            }

            $percentage = null;
            try {
                $percentage = Percentage::normalize($item['percentage'] ?? null);
                $total = $total->plus($percentage);
            } catch (InvalidArgumentException $exception) {
                $errors["installments.$index.percentage"] = $exception->getMessage();
            }

            $date = $item['due_date'] ?? null;
            if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                $errors["installments.$index.due_date"] = 'La date doit etre valide au format AAAA-MM-JJ.';
            }
            $normalized[] = ['rank' => $rank, 'percentage' => $percentage, 'due_date' => $date];
        }
        if ($errors === [] && ! $total->isEqualTo('100')) {
            $errors['installments'] = 'La somme des pourcentages doit etre exactement 100 %.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }
}
