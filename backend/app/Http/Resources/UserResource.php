<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Utilisateur connecté, tel que décrit par le schéma `User` de docs/openapi.yaml.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            // Le rôle vient de Spatie (règle n° 2 du CONTRIBUTING) : la colonne `users.role` est ignorée.
            'role' => $this->getRoleNames()->first(),
            'guardian_id' => $this->guardian?->id,
        ];
    }
}
