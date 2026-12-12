<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnrollmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'student_id' => (int) $this->student_id,
            'academic_year_id' => (int) $this->academic_year_id,
            'class_id' => (int) $this->class_id,
            'status' => $this->status,
            'discount_amount' => (int) $this->discount_amount,
            'enrolled_at' => $this->enrolled_at?->toJSON(),
            'student_fees' => StudentFeeResource::collection($this->whenLoaded('studentFees')),
            'optional_fee_types' => FeeTypeResource::collection($this->whenLoaded('optionalFeeTypes')),
        ];
    }
}
