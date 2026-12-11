<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\User;

/**
 * @brief Politique d'autorisation sur les paiements (US-04 / US-17).
 */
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

    public function createCash(User $user, Enrollment $enrollment): bool
    {
        return $user->hasAnyRole(['accountant', 'secretary']);
    }

    /**
     * @brief Détermine si l'utilisateur peut initier un paiement MoMo pour une inscription.
     *
     * @param  User  $user  Utilisateur authentifié.
     * @param  Enrollment  $enrollment  Inscription visée.
     * @return bool `true` si l'initiation est autorisée.
     */
    public function createMomo(User $user, Enrollment $enrollment): bool
    {
        if ($user->hasRole('secretary')) {
            return true;
        }

        if (! $user->hasRole('guardian')) {
            return false;
        }

        $enrollment->loadMissing('student.guardians');

        return $this->isGuardianOfEnrollment($user, $enrollment);
    }

    public function update(User $user, Payment $payment): bool
    {
        return $user->hasRole('accountant');
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }

    private function isGuardianOfEnrollment(User $user, ?Enrollment $enrollment): bool
    {
        if (! $enrollment || ! $enrollment->student) {
            return false;
        }

        return $enrollment->student->guardians
            ->contains(fn ($guardian) => (int) $guardian->user_id === (int) $user->id);
    }
}
