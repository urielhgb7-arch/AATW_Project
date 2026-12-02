<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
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

    public function view(User $user, Payment $payment): bool
    {
        if ($user->hasAnyRole(['accountant', 'secretary'])) {
            return true;
        }

        if ($user->hasRole('guardian')) {
            $guardianId = $user->guardian?->id;

            return $guardianId !== null
                && $payment->enrollment()
                    ->whereHas('student.guardians', fn ($q) => $q->whereKey($guardianId))
                    ->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['accountant', 'secretary']);
    }

    public function update(User $user, Payment $payment): bool
    {
        return $user->hasRole('accountant');
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }
}
