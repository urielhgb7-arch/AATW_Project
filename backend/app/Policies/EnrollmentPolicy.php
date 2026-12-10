<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\User;

class EnrollmentPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['accountant', 'secretary', 'guardian']);
    }

    public function view(User $user, Enrollment $enrollment): bool
    {
        if ($user->hasAnyRole(['accountant', 'secretary'])) {
            return true;
        }

        if ($user->hasRole('guardian')) {
            $guardianId = $user->guardian?->id;

            return $guardianId !== null
                && $enrollment->student()->whereHas('guardians', fn ($q) => $q->whereKey($guardianId))->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('secretary');
    }

    public function update(User $user, Enrollment $enrollment): bool
    {
        return $user->hasRole('secretary');
    }

    public function confirm(User $user, Enrollment $enrollment): bool
    {
        return $user->hasRole('secretary');
    }

    public function delete(User $user, Enrollment $enrollment): bool
    {
        return false;
    }
}
