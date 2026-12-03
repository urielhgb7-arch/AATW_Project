<?php

namespace App\Services\Fees;

use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\StudentFee;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Frais généraux d'une inscription (US-16) : cantine, transport, assurance…
 *
 * - Les frais généraux **obligatoires** du niveau sont toujours facturés.
 * - Les frais généraux **facultatifs** ne le sont que s'ils ont été cochés.
 * - Le montant vient du barème (`fee_schedules`) de l'année et du niveau de la classe.
 *
 * US-14 (FeeGenerator) appelle `generateGeneralFeeLines()` à la confirmation.
 * `POST /enrollments/{id}/fees` s'appuie sur `addGeneralFee()`.
 */
class GeneralFeeService
{
    public const KIND_GENERAL = 'general';

    /**
     * Frais facultatifs proposés pour une année et un niveau, avec leur montant.
     *
     * @return Collection<int, FeeSchedule>
     */
    public function optionalFeesFor(int $academicYearId, string $level): Collection
    {
        return $this->generalSchedules($academicYearId, $level)
            ->filter(fn (FeeSchedule $schedule) => ! $schedule->feeType->is_mandatory)
            ->values();
    }

    /**
     * Frais généraux obligatoires d'une année et d'un niveau.
     *
     * @return Collection<int, FeeSchedule>
     */
    public function mandatoryFeesFor(int $academicYearId, string $level): Collection
    {
        return $this->generalSchedules($academicYearId, $level)
            ->filter(fn (FeeSchedule $schedule) => $schedule->feeType->is_mandatory)
            ->values();
    }

    /**
     * Enregistre les frais facultatifs cochés pour une inscription en attente.
     * Remplace le choix précédent. Les frais obligatoires transmis sont acceptés
     * mais non stockés : ils sont de toute façon facturés.
     *
     * @param  array<int, mixed>  $feeTypeIds
     * @return Collection<int, FeeType> Frais facultatifs retenus.
     *
     * @throws ValidationException Si un frais n'est pas un frais général proposé pour ce niveau.
     * @throws ConflictHttpException Si l'inscription n'est plus en attente.
     */
    public function selectOptionalFees(Enrollment $enrollment, array $feeTypeIds): Collection
    {
        if ($enrollment->status !== 'pending') {
            throw new ConflictHttpException(
                'Les frais facultatifs se choisissent avant la confirmation. Utilisez l’ajout d’un frais général.'
            );
        }

        $schedules = $this->schedulesForEnrollment($enrollment)
            ->keyBy(fn (FeeSchedule $schedule) => (int) $schedule->fee_type_id);
        $errors = [];
        $optionalIds = [];

        foreach (array_values($feeTypeIds) as $index => $id) {
            $schedule = is_int($id) || ctype_digit((string) $id) ? $schedules->get((int) $id) : null;

            if ($schedule === null) {
                $errors["optional_fee_type_ids.{$index}"] = [
                    'Ce frais n’est pas un frais général proposé pour ce niveau et cette année.',
                ];

                continue;
            }

            if (! $schedule->feeType->is_mandatory) {
                $optionalIds[] = (int) $id;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $optionalIds = array_values(array_unique($optionalIds));
        $enrollment->optionalFeeTypes()->sync($optionalIds);

        return FeeType::query()->whereKey($optionalIds)->orderBy('label')->get();
    }

    /**
     * Crée les lignes de frais généraux : tous les obligatoires + les facultatifs cochés.
     * Idempotent : un frais déjà présent sur l'inscription n'est pas recréé.
     *
     * @return Collection<int, StudentFee> Lignes créées par cet appel.
     *
     * @throws ConflictHttpException Si un choix non facturé n'est plus proposé.
     */
    public function generateGeneralFeeLines(Enrollment $enrollment, ?CarbonInterface $dueDate = null): Collection
    {
        return DB::transaction(function () use ($enrollment, $dueDate): Collection {
            $locked = Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $selected = $locked->optionalFeeTypes()->pluck('fee_types.id')->map(fn ($id) => (int) $id)->all();

            $schedules = $this->schedulesForEnrollment($locked);
            $available = $schedules->pluck('fee_type_id')->map(fn ($id) => (int) $id)->all();
            $missing = array_values(array_diff($selected, $available));

            if ($missing !== []) {
                // A choice can outlive its schedule (or a type can change kind).
                // Already-billed lines remain idempotent even if references change.
                $billed = StudentFee::query()
                    ->where('enrollment_id', $locked->id)
                    ->whereNull('installment_rank')
                    ->whereIn('fee_type_id', $missing)
                    ->pluck('fee_type_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if (array_diff($missing, $billed) !== []) {
                    throw new ConflictHttpException(
                        'Un frais facultatif choisi ne peut plus etre facture. Corrigez le choix ou le bareme avant confirmation.'
                    );
                }
            }

            $toBill = $schedules->filter(
                fn (FeeSchedule $schedule) => $schedule->feeType->is_mandatory
                    || in_array((int) $schedule->fee_type_id, $selected, true)
            );

            $alreadyBilled = $this->billedGeneralFeeTypeIds($locked);

            return $toBill
                ->reject(fn (FeeSchedule $schedule) => in_array((int) $schedule->fee_type_id, $alreadyBilled, true))
                ->map(fn (FeeSchedule $schedule) => $this->createLine($locked, $schedule, $dueDate))
                ->values();
        });
    }

    /**
     * Ajoute un frais général à une inscription (`POST /enrollments/{id}/fees`).
     *
     * @throws ValidationException Si le frais n'est pas général, n'a pas de barème ou est déjà facturé.
     */
    public function addGeneralFee(Enrollment $enrollment, int $feeTypeId, ?CarbonInterface $dueDate = null): StudentFee
    {
        return DB::transaction(function () use ($enrollment, $feeTypeId, $dueDate): StudentFee {
            $locked = Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'fee_type_id' => ['Impossible d’ajouter un frais à une inscription annulée.'],
                ]);
            }

            $schedule = $this->schedulesForEnrollment($locked)
                ->first(fn (FeeSchedule $candidate) => (int) $candidate->fee_type_id === $feeTypeId);

            if ($schedule === null) {
                throw ValidationException::withMessages([
                    'fee_type_id' => ['Ce frais n’est pas un frais général proposé pour ce niveau et cette année.'],
                ]);
            }

            if (in_array($feeTypeId, $this->billedGeneralFeeTypeIds($locked), true)) {
                throw ValidationException::withMessages([
                    'fee_type_id' => ['Ce frais est déjà facturé pour cette inscription.'],
                ]);
            }

            return $this->createLine($locked, $schedule, $dueDate);
        });
    }

    /**
     * @return Collection<int, FeeSchedule>
     */
    private function schedulesForEnrollment(Enrollment $enrollment): Collection
    {
        $level = $enrollment->schoolClass()->value('level');

        return $level === null
            ? collect()
            : $this->generalSchedules((int) $enrollment->academic_year_id, (string) $level);
    }

    /**
     * @return Collection<int, FeeSchedule>
     */
    private function generalSchedules(int $academicYearId, string $level): Collection
    {
        return FeeSchedule::query()
            ->with('feeType')
            ->where('academic_year_id', $academicYearId)
            ->where('level', $level)
            ->whereHas('feeType', fn ($query) => $query->where('kind', self::KIND_GENERAL))
            ->get()
            ->sortBy(fn (FeeSchedule $schedule) => $schedule->feeType->label)
            ->values();
    }

    /**
     * @return array<int, int>
     */
    private function billedGeneralFeeTypeIds(Enrollment $enrollment): array
    {
        return StudentFee::query()
            ->where('enrollment_id', $enrollment->id)
            ->whereNull('installment_rank')
            ->whereHas('feeType', fn ($query) => $query->where('kind', self::KIND_GENERAL))
            ->pluck('fee_type_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function createLine(Enrollment $enrollment, FeeSchedule $schedule, ?CarbonInterface $dueDate): StudentFee
    {
        return StudentFee::create([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => $schedule->fee_type_id,
            'installment_rank' => null,
            'amount_due' => (int) $schedule->amount,
            'amount_paid' => 0,
            'due_date' => $dueDate?->toDateString(),
            'status' => StudentFeeStatus::Pending,
        ]);
    }
}
