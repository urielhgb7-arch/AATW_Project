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
            // The controller emits this exact decimal as a JSON number without a float round-trip.
            'percentage' => (string) $this->percentage,
            'due_date' => $this->due_date->format('Y-m-d'),
        ];
    }
}
