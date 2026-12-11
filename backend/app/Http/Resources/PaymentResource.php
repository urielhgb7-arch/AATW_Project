<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @brief Sérialisation d'un paiement au format plat OpenAPI (sans enveloppe `data`).
 */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $student = $this->whenLoaded('enrollment', fn () => $this->enrollment?->student);
        $studentName = $student ? trim("{$student->first_name} {$student->last_name}") : null;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'enrollment_id' => $this->enrollment_id,
            'target_student_fee_id' => $this->target_student_fee_id,
            'student_name' => $studentName,
            'method' => $this->method,
            'amount' => $this->amount,
            'status' => $this->status instanceof PaymentStatus ? $this->status->value : $this->status,
            'payer_phone' => $this->payer_phone,
            'provider_ref' => $this->provider_ref,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'receipt_number' => $this->receipt_number,
            'failure_reason' => null,
            'allocations' => $this->whenLoaded('allocations', function () {
                return $this->allocations->map(fn ($allocation) => [
                    'student_fee_id' => $allocation->student_fee_id,
                    'label' => $allocation->studentFee?->feeType?->label,
                    'amount' => $allocation->amount,
                ])->values();
            }, []),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
