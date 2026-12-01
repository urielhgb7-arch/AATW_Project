<?php

namespace App\Services\Fees;

use App\Models\AcademicYear;
use App\Models\InstallmentPlan;
use App\Support\ReferenceDatabaseErrors;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class InstallmentPlanService
{
    /** Replace a complete year/level plan under the shared parent-year lock. */
    public function replace(int $academicYearId, string $level, array $installments): Collection
    {
        Validator::make(['level' => $level], ['level' => ['required', 'string', 'max:255']])->validate();
        $normalized = app(InstallmentInput::class)->normalize($installments);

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
            $others = InstallmentPlan::query()
                ->where('academic_year_id', $academicYearId)
                ->where('level', $installment->level)
                ->where('id', '!=', $id)
                ->get(['percentage']);

            // Removing the only row removes the whole plan; otherwise a remaining
            // plan is allowed only if it still totals exactly 100 percent.
            if ($others->isNotEmpty()) {
                $total = BigDecimal::zero();
                foreach ($others as $other) {
                    $total = $total->plus((string) $other->percentage);
                }
                abort_unless($total->isEqualTo('100'), 409, 'La suppression laisserait un plan incomplet.');
            }
            $installment->delete();
        }, 3));
    }
}
