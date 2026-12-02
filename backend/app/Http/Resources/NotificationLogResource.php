<?php

namespace App\Http\Resources;

use App\Models\NotificationLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Représentation d'une ligne de notification_logs (story US-39).
 *
 * @mixin NotificationLog
 */
class NotificationLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'template_key' => $this->template_key,
            'channel' => $this->channel,
            'status' => $this->status,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(),
            'guardian' => $this->whenLoaded('guardian', fn (): array => [
                'id' => $this->guardian->id,
                'full_name' => $this->guardian->full_name,
                'email' => $this->guardian->email,
                'phone_momo' => $this->guardian->phone_momo,
            ]),
        ];
    }
}
