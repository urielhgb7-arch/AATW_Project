<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class ReferenceDatabaseErrors
{
    /** Convert expected constraint races to a stable API error, without swallowing other SQL errors. */
    public static function handle(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException $exception) {
            $field = match ($exception->index) {
                'academic_years_label_unique' => 'label',
                'fee_types_code_unique' => 'code',
                'fee_schedules_fee_type_id_level_academic_year_id_unique' => 'fee_type_id',
                default => null,
            };

            if ($field !== null) {
                throw ValidationException::withMessages([$field => 'Cette valeur existe deja.']);
            }

            if ($exception->index === 'installment_plans_academic_year_id_level_rank_unique') {
                abort(409, 'Le plan a ete modifie simultanement. Reessayez.');
            }

            if ($exception->index === 'academic_years_one_current_unique') {
                abort(409, 'Une autre annee est devenue courante. Reessayez.');
            }

            throw $exception;
        } catch (QueryException $exception) {
            // 23503 (PostgreSQL ≤ 16) ou 23001 (versions récentes) : clé étrangère refusant la suppression.
            if (in_array($exception->getCode(), ['23503', '23001'], true)) {
                abort(409, 'La ressource est utilisee ou une reference a ete supprimee.');
            }

            throw $exception;
        }
    }
}
