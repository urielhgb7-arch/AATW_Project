<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentFeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'enrollment_id' => (int) $this->enrollment_id,
            'fee_type_id' => (int) $this->fee_type_id,
            'installment_rank' => $this->installment_rank === null ? null : (int) $this->installment_rank,
            'amount_due' => (int) $this->amount_due,
            'amount_paid' => (int) $this->amount_paid,
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
        ];
    }
}
