<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class GuardianResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (int) $this->id, 'full_name' => $this->full_name, 'phone_momo' => $this->phone_momo,
            'email' => $this->email, 'email_notifications' => (bool) $this->email_notifications, 'user_id' => $this->user_id];
    }
}
