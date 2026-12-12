<?php

namespace App\Http\Resources;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Refund */
final class RefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['payment:id,uuid', 'requestedBy:id,name', 'approvedBy:id,name']);

        return [
            'id' => $this->id,
            'payment_uuid' => $this->payment?->uuid,
            'amount' => (int) $this->amount,
            'reason' => (string) $this->reason,
            'status' => $this->status->value,
            'requested_by' => (string) ($this->requestedBy?->name ?? ''),
            'approved_by' => $this->approvedBy?->name,
            'rejection_reason' => $this->rejection_reason,
            'provider_ref' => $this->provider_ref,
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
