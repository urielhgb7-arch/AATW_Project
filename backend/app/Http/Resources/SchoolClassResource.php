<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolClassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'level' => $this->level,
            'capacity' => $this->when($this->capacity !== null, $this->capacity),
            'academic_year_id' => (int) $this->academic_year_id,
            'enrolled_count' => (int) $this->enrollments_count,
        ];
    }
}
