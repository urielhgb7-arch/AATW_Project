<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstallmentPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'academic_year_id' => (int) $this->academic_year_id,
            'level' => $this->level,
            'rank' => (int) $this->rank,
            // Eloquent's decimal cast is a string, but the OpenAPI schema requires a number.
            'percentage' => (float) $this->percentage,
            'due_date' => $this->due_date->format('Y-m-d'),
        ];
    }
}
