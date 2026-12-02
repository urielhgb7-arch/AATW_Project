<?php

namespace Tests\Unit;

use App\Models\FeeType;
use App\Models\StudentFee;
use App\Services\Payments\PaymentAllocationOrder;
use Tests\TestCase;

class PaymentAllocatorOrderTest extends TestCase
{
    public function test_target_then_registration_then_dates_with_nulls_last_and_stable_ids(): void
    {
        $fees = collect([
            $this->fee(7, 'general', null),
            $this->fee(3, 'tuition', '2026-02-01'),
            $this->fee(2, 'registration', null),
            $this->fee(8, 'general', '2026-05-01'),
            $this->fee(6, 'general', '2025-12-01'),
            $this->fee(1, 'tuition', '2026-02-01'),
            $this->fee(4, 'registration', '2026-03-01'),
        ]);

        $ordered = (new PaymentAllocationOrder)->sort($fees, 8);

        $this->assertSame([8, 4, 2, 6, 1, 3, 7], $ordered->pluck('id')->all());
    }

    public function test_without_target_all_registration_lines_precede_other_fees(): void
    {
        $fees = collect([
            $this->fee(2, 'tuition', '2020-01-01'),
            $this->fee(3, 'registration', null),
            $this->fee(1, 'registration', null),
        ]);

        $ordered = (new PaymentAllocationOrder)->sort($fees);

        $this->assertSame([1, 3, 2], $ordered->pluck('id')->all());
    }

    private function fee(int $id, string $kind, ?string $dueDate): StudentFee
    {
        $fee = new StudentFee;
        $fee->forceFill(['id' => $id, 'due_date' => $dueDate]);
        $fee->setRelation('feeType', new FeeType(['kind' => $kind]));

        return $fee;
    }
}
