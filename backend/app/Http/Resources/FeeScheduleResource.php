<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'fee_type_id' => (int) $this->fee_type_id,
            'level' => $this->level,
            'academic_year_id' => (int) $this->academic_year_id,
            'amount' => (int) $this->amount,
            'fee_type' => new FeeTypeResource($this->whenLoaded('feeType')),
        ];
    }
}
