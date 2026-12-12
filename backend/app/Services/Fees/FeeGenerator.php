<?php

namespace App\Services\Fees;

use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\StudentFee;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Génère les lignes de frais d'une inscription à sa confirmation (US-14) :
 * les tranches de scolarité puis les frais généraux (via GeneralFeeService).
 *
 * La somme des tranches est exactement le total dû : le reste de l'arrondi
 * est reporté sur la dernière tranche. Les montants restent des entiers FCFA.
 */
class FeeGenerator
{
    public function generate(Enrollment $enrollment): Collection
    {
        return DB::transaction(function () use ($enrollment): Collection {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            return $this->createTuitionInstallments($locked)
                ->concat(app(GeneralFeeService::class)->generateGeneralFeeLines($locked))
                ->values();
        });
    }

    /**
     * Crée les tranches de scolarité manquantes. Idempotent : un rang déjà
     * présent pour cette inscription n'est pas recréé.
     *
     * @return Collection<int, StudentFee>
     */
    public function createTuitionInstallments(Enrollment $enrollment): Collection
    {
        $feeType = FeeType::query()->where('kind', 'tuition')->first();

        if ($feeType === null) {
            throw ValidationException::withMessages([
                'fee_type' => ['Aucun type de frais de scolarité n’est configuré.'],
            ]);
        }

        $level = $enrollment->schoolClass()->value('level');

        if ($level === null) {
            throw ValidationException::withMessages([
                'level' => ['La classe de l’inscription ne possède pas de niveau.'],
            ]);
        }

        $schedule = FeeSchedule::query()
            ->where('fee_type_id', $feeType->id)
            ->where('academic_year_id', $enrollment->academic_year_id)
            ->where('level', $level)
            ->first();

        if ($schedule === null) {
            throw ValidationException::withMessages([
                'fee_schedule' => ['Aucun barème de scolarité pour ce niveau et cette année.'],
            ]);
        }

        $plans = InstallmentPlan::query()
            ->where('academic_year_id', $enrollment->academic_year_id)
            ->where('level', $level)
            ->orderBy('rank')
            ->get();

        if ($plans->isEmpty()) {
            throw ValidationException::withMessages([
                'installment_plan' => ['Aucun plan de tranches pour ce niveau et cette année.'],
            ]);
        }

        $total = (int) $schedule->amount;
        $existingRanks = StudentFee::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('fee_type_id', $feeType->id)
            ->whereNotNull('installment_rank')
            ->pluck('installment_rank')
            ->map(fn ($rank) => (int) $rank)
            ->all();

        $lastIndex = $plans->count() - 1;
        $allocated = 0;
        $created = new Collection;

        foreach ($plans as $index => $plan) {
            $rank = (int) $plan->rank;
            $amount = $index === $lastIndex
                ? $total - $allocated
                : $this->percentageAmount($total, (string) $plan->percentage);
            $allocated += $amount;

            if (in_array($rank, $existingRanks, true)) {
                continue;
            }

            $created->push(StudentFee::create([
                'enrollment_id' => $enrollment->id,
                'fee_type_id' => $feeType->id,
                'installment_rank' => $rank,
                'amount_due' => $amount,
                'amount_paid' => 0,
                'due_date' => $plan->due_date?->toDateString(),
                'status' => StudentFeeStatus::Pending,
            ]));
        }

        return $created;
    }

    private function percentageAmount(int $total, string $percentage): int
    {
        return BigDecimal::of((string) $total)
            ->multipliedBy(BigDecimal::of($percentage))
            ->dividedBy(100, 0, RoundingMode::HalfUp)
            ->toInt();
    }
}
