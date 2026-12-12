<?php

namespace App\Services\References;

use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Support\ReferenceDatabaseErrors;
use Illuminate\Support\Facades\DB;

class SchoolClassService
{
    public function create(array $data): SchoolClass
    {
        return ReferenceDatabaseErrors::handle(fn () => SchoolClass::query()->create($data));
    }

    public function update(int $id, array $data): SchoolClass
    {
        return ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($id, $data): SchoolClass {
            $class = SchoolClass::query()->lockForUpdate()->findOrFail($id);

            $changesHistoricalClassification = (int) $data['academic_year_id'] !== (int) $class->academic_year_id
                || $data['level'] !== $class->level;
            if ($changesHistoricalClassification && Enrollment::withTrashed()->where('class_id', $id)->exists()) {
                abort(409, 'Impossible de changer l\'annee ou le niveau d\'une classe ayant des inscriptions.');
            }

            $class->update($data);

            return $class->refresh()->loadCount('enrollments');
        }, 3));
    }

    public function delete(int $id): void
    {
        ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($id): void {
            $class = SchoolClass::query()->lockForUpdate()->findOrFail($id);
            abort_if(Enrollment::withTrashed()->where('class_id', $id)->exists(), 409, 'Cette classe possede des inscriptions.');
            $class->delete();
        }, 3));
    }
}
