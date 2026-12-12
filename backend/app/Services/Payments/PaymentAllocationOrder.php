<?php

namespace App\Services\Payments;

use App\Models\StudentFee;
use Illuminate\Support\Collection;

final class PaymentAllocationOrder
{
    /**
     * @param  Collection<int, StudentFee>  $fees
     * @return Collection<int, StudentFee>
     */
    public function sort(Collection $fees, ?int $targetStudentFeeId = null): Collection
    {
        return $fees->sort(function (StudentFee $left, StudentFee $right) use ($targetStudentFeeId): int {
            $targetOrder = ($left->id === $targetStudentFeeId ? 0 : 1)
                <=> ($right->id === $targetStudentFeeId ? 0 : 1);
            if ($targetOrder !== 0) {
                return $targetOrder;
            }

            $kindOrder = ($left->feeType->kind === 'registration' ? 0 : 1)
                <=> ($right->feeType->kind === 'registration' ? 0 : 1);
            if ($kindOrder !== 0) {
                return $kindOrder;
            }

            $leftDate = $left->due_date?->toDateString();
            $rightDate = $right->due_date?->toDateString();
            if ($leftDate === null && $rightDate !== null) {
                return 1;
            }
            if ($leftDate !== null && $rightDate === null) {
                return -1;
            }
            if ($leftDate !== null && $rightDate !== null && $leftDate !== $rightDate) {
                return strcmp($leftDate, $rightDate);
            }

            return $left->id <=> $right->id;
        })->values();
    }
}
