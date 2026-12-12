<?php

namespace App\Http\Resources;

use App\Models\NotificationLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @brief Une ligne de `notification_logs` (story US-39).
 *
 * Champs alignés sur le schéma `NotificationLog` du contrat : le parent est
 * exposé à plat (`guardian_name`), sans objet imbriqué.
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
            'guardian_name' => $this->guardian?->full_name,
            'template_key' => $this->template_key,
            'channel' => $this->channel,
            'status' => $this->status,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'error' => $this->error,
        ];
    }
}
