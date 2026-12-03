<?php

namespace App\Services\References;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use App\Support\ReferenceDatabaseErrors;
use Illuminate\Support\Facades\DB;

class AcademicYearService
{
    // Transaction-scoped PostgreSQL advisory lock shared by all changes to current-year state.
    public const LOCK_NAMESPACE = 1431515442;

    public const CURRENT_YEAR_LOCK = 1;

    public function create(array $data): AcademicYear
    {
        return ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($data): AcademicYear {
            $this->lockCurrentYear();

            if ($data['is_current'] ?? false) {
                AcademicYear::query()->where('is_current', true)->update(['is_current' => false]);
            }

            return AcademicYear::query()->create($data);
        }, 3));
    }

    public function update(int $id, array $data): AcademicYear
    {
        return ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($id, $data): AcademicYear {
            $this->lockCurrentYear();
            $year = AcademicYear::query()->lockForUpdate()->findOrFail($id);

            if ($data['is_current'] ?? false) {
                AcademicYear::query()->where('is_current', true)->where('id', '!=', $id)->update(['is_current' => false]);
            }

            $year->update($data);

            return $year->refresh();
        }, 3));
    }

    public function delete(int $id): void
    {
        ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($id): void {
            $year = AcademicYear::query()->lockForUpdate()->findOrFail($id);

            // Lock the cascaded classes too: an enrollment can reference a class whose
            // own academic_year_id differs from the enrollment's year.
            $classIds = SchoolClass::query()->where('academic_year_id', $id)->orderBy('id')->lockForUpdate()->pluck('id');
            $used = Enrollment::withTrashed()->where(function ($query) use ($id, $classIds): void {
                $query->where('academic_year_id', $id)->orWhereIn('class_id', $classIds);
            })->exists();

            abort_if($used, 409, 'Cette annee ou une de ses classes possede des inscriptions.');
            abort_if($classIds->isNotEmpty()
                || FeeSchedule::query()->where('academic_year_id', $id)->exists()
                || InstallmentPlan::query()->where('academic_year_id', $id)->exists(),
                409, 'Cette annee possede des classes, baremes ou plans de tranches.');

            $year->delete();
        }, 3));
    }

    private function lockCurrentYear(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?, ?)', [self::LOCK_NAMESPACE, self::CURRENT_YEAR_LOCK]);
    }
}
