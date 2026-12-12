<?php

namespace App\Policies;

use App\Models\Guardian;
use App\Models\User;

final class GuardianPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole('admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole('secretary');
    }

    public function view(User $user, Guardian $guardian): bool
    {
        return $user->hasRole('secretary');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('secretary');
    }

    public function update(User $user, Guardian $guardian): bool
    {
        return $user->hasRole('secretary');
    }

    public function delete(User $user, Guardian $guardian): bool
    {
        return false;
    }
}
