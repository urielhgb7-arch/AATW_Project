<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

abstract class ReferencePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->hasAnyRole($user, ['admin', 'accountant', 'secretary']);
    }

    public function view(User $user, Model $model): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->hasAnyRole($user, ['admin']);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->create($user);
    }

    private function hasAnyRole(User $user, array $roles): bool
    {
        // Spatie is the sole role source; the legacy users.role column is not an authorization fallback.
        return method_exists($user, 'hasAnyRole') && $user->hasAnyRole($roles);
    }
}
