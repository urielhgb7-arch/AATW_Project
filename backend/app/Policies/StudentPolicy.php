<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

class StudentPolicy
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

    public function view(User $user, Student $student): bool
    {
        if ($user->hasAnyRole(['accountant', 'secretary'])) {
            return true;
        }

        if ($user->hasRole('guardian')) {
            $guardianId = $user->guardian?->id;

            return $guardianId !== null
                && $student->guardians()->whereKey($guardianId)->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('secretary');
    }

    public function update(User $user, Student $student): bool
    {
        return $user->hasRole('secretary');
    }

    public function delete(User $user, Student $student): bool
    {
        return false;
    }
}
