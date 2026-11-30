<?php

namespace App\Services\Fees;

use App\Models\AcademicYear;
use App\Models\InstallmentPlan;
use App\Rules\ValidPercentage;
use App\Support\Percentage;
use App\Support\ReferenceDatabaseErrors;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class InstallmentPlanService
{
    /** Replace a complete year/level plan under a shared parent-row lock. */
    public function replace(int $academicYearId, string $level, array $installments): Collection
    {
        // Validate again at the service boundary so non-HTTP callers cannot
        // persist a partially specified or invalid plan.
        Validator::make(['level' => $level, 'installments' => $installments], [
            'level' => ['required', 'string', 'max:255'],
            'installments' => ['bail', 'required', 'array', 'list', 'between:1,10000'],
            'installments.*' => ['required', 'array'],
            'installments.*.rank' => ['required', 'integer:strict', 'between:1,2147483647', 'distinct'],
            'installments.*.percentage' => ['required', new ValidPercentage],
            'installments.*.due_date' => ['required', 'date_format:Y-m-d'],
        ])->validate();

        $ranks = [];
        $total = 0;
        $normalized = [];

        foreach ($installments as $item) {
            try {
                $points = Percentage::basisPoints($item['percentage'] ?? null);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['installments' => $exception->getMessage()]);
            }
            $rank = (int) ($item['rank'] ?? 0);
            if ($rank < 1 || $rank > 2147483647 || in_array($rank, $ranks, true)) {
                throw ValidationException::withMessages(['installments' => 'Les rangs doivent etre positifs et uniques.']);
            }
            $ranks[] = $rank;
            $total += $points;
            $normalized[] = [
                'rank' => $rank,
                'percentage' => Percentage::decimal($points),
                'due_date' => $item['due_date'],
            ];
        }

        if ($total !== 10000) {
            throw ValidationException::withMessages(['installments' => 'La somme des pourcentages doit etre exactement 100 %.']);
        }

        return ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($academicYearId, $level, $normalized): Collection {
            AcademicYear::query()->lockForUpdate()->findOrFail($academicYearId);
            InstallmentPlan::query()->where('academic_year_id', $academicYearId)->where('level', $level)->delete();

            foreach ($normalized as $item) {
                InstallmentPlan::query()->create($item + [
                    'academic_year_id' => $academicYearId,
                    'level' => $level,
                ]);
            }

            return InstallmentPlan::query()->where('academic_year_id', $academicYearId)->where('level', $level)->orderBy('rank')->get();
        }, 3));
    }

    public function delete(int $id, int $academicYearId): void
    {
        ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($id, $academicYearId): void {
            AcademicYear::query()->lockForUpdate()->findOrFail($academicYearId);
            $installment = InstallmentPlan::query()->where('academic_year_id', $academicYearId)->findOrFail($id);
            $otherInstallments = InstallmentPlan::query()
                ->where('academic_year_id', $academicYearId)
                ->where('level', $installment->level)
                ->where('id', '!=', $id)
                ->get();

            // Deleting the only installment is deliberately conservative while the
            // contract for deleting an entire plan is still being clarified.
            if ($otherInstallments->isEmpty()) {
                abort(409, 'La suppression de l\'unique tranche n\'est pas autorisee.');
            }

            $total = $otherInstallments->sum(fn (InstallmentPlan $item): int => Percentage::basisPoints((float) $item->percentage));
            abort_if($total !== 10000, 409, 'La suppression laisserait un plan incomplet.');
            $installment->delete();
        }, 3));
    }
}
