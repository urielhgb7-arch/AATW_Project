<?php

namespace App\Services\References;

use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\StudentFee;
use App\Support\ReferenceDatabaseErrors;
use Illuminate\Support\Facades\DB;

class FeeTypeService
{
    public function delete(int $id): void
    {
        ReferenceDatabaseErrors::handle(fn () => DB::transaction(function () use ($id): void {
            $feeType = FeeType::query()->lockForUpdate()->findOrFail($id);
            abort_if(StudentFee::query()->where('fee_type_id', $id)->exists(), 409, 'Ce type de frais a deja ete facture.');
            abort_if(FeeSchedule::query()->where('fee_type_id', $id)->exists(), 409, 'Ce type de frais possede des baremes.');
            $feeType->delete();
        }, 3));
    }
}
