<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'label' => $this->label,
            'kind' => $this->kind,
            'is_mandatory' => (bool) $this->is_mandatory,
        ];
    }
}
