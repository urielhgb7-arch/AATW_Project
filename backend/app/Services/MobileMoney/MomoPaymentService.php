<?php

namespace App\Services\MobileMoney;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Jobs\PollMomoStatus;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Models\User;
use App\Policies\PaymentPolicy;
use App\Services\Payments\PaymentAllocationException;
use App\Services\Payments\PaymentAllocationIntent;
use App\Services\Payments\PaymentAllocator;
use App\Services\Payments\VerifiedPaymentEvidence;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @brief Orchestre l'initiation sécurisée des paiements Mobile Money (US-17).
 *
 * Garantit côté serveur le contrôle d'accès, l'enregistrement immuable de
 * l'intention d'affectation avant tout appel réseau, le verrouillage dans l'ordre
 * US-23, le plafonnement au solde disponible et l'idempotence stricte.
 */
class MomoPaymentService
{
    private const MAX_PAYMENT_AMOUNT = 2_147_483_647;

    public function __construct(
        private readonly MobileMoneyGateway $gateway,
        private readonly PaymentPolicy $policy,
        private readonly PaymentAllocationIntent $allocationIntent,
        private readonly PaymentAllocator $allocator,
    ) {}

    /**
     * @brief Crée un paiement `initiated` avec son intention puis sollicite la passerelle pour passer à `pending`.
     *
     * @param  User  $actor  Utilisateur authentifié initiant le paiement.
     * @param  int  $enrollmentId  Identifiant de l'inscription ciblée.
     * @param  int  $requestedAmount  Montant demandé en FCFA (plafonné au solde disponible).
     * @param  string  $payerPhone  Numéro Mobile Money du payeur.
     * @param  int|null  $studentFeeId  Ligne de frais prioritaire optionnelle.
     * @param  string|null  $idempotencyKey  Clé d'idempotence fournie par le client.
     * @return Payment Paiement créé ou rejoué par idempotence.
     *
     * @throws AuthorizationException|ConflictHttpException|ValidationException|MomoGatewayException|LogicException
     */
    public function initiate(
        User $actor,
        int $enrollmentId,
        int $requestedAmount,
        string $payerPhone,
        ?int $studentFeeId = null,
        ?string $idempotencyKey = null,
    ): Payment {
        // Hors harnais RefreshDatabase (qui encapsule chaque test), aucune transaction
        // englobante ne doit être ouverte avant l'appel opérateur.
        if (! app()->runningUnitTests() && DB::connection()->transactionLevel() > 0) {
            throw new LogicException('L’initiation MoMo ne doit jamais être appelée dans une transaction englobante.');
        }

        $baselineTransactionLevel = DB::connection()->transactionLevel();
        $enrollment = Enrollment::with('student.guardians')->findOrFail($enrollmentId);

        if (! $this->policy->createMomo($actor, $enrollment)) {
            throw new AuthorizationException('Action non autorisée pour cette inscription.');
        }

        $normalizedPhone = ltrim(trim($payerPhone), '+');
        $normalizedKey = $this->normalizeIdempotencyKey($idempotencyKey);
        $requestHash = $this->buildRequestHash($enrollment->id, $studentFeeId, $requestedAmount, $normalizedPhone);

        // Vérifier l'idempotence avant le solde permet qu'un retry réseau réussisse
        // même si le paiement initial a déjà soldé l'inscription entre temps.
        if ($normalizedKey !== null) {
            $existing = $this->findByActorAndKey($actor->id, $normalizedKey);
            if ($existing !== null) {
                return $this->resolveIdempotentReplay($existing, $requestHash);
            }
        }

        $payment = $this->createLockedPaymentRecord(
            $actor,
            $enrollment->id,
            $studentFeeId,
            $requestedAmount,
            $normalizedPhone,
            $normalizedKey,
            $requestHash,
        );

        if ($payment->status !== PaymentStatus::Initiated) {
            return $payment;
        }

        if (DB::connection()->transactionLevel() > $baselineTransactionLevel) {
            throw new LogicException('Aucun appel réseau ne peut être exécuté sous verrou ou transaction.');
        }

        return $this->dispatchToGateway($payment);
    }

    /**
     * @brief Vérifie le droit de lecture d'un paiement via `PaymentPolicy`.
     *
     * @param  User  $actor  Utilisateur authentifié.
     * @param  Payment  $payment  Paiement consulté.
     *
     * @throws AuthorizationException Si le parent n'est pas lié à l'élève.
     */
    public function assertCanViewPayment(User $actor, Payment $payment): void
    {
        if (! $this->policy->view($actor, $payment)) {
            throw new AuthorizationException('Vous ne pouvez consulter que les paiements de vos enfants.');
        }
    }

    private function createLockedPaymentRecord(
        User $actor,
        int $enrollmentId,
        ?int $studentFeeId,
        int $requestedAmount,
        string $normalizedPhone,
        ?string $normalizedKey,
        string $requestHash,
    ): Payment {
        try {
            return DB::transaction(function () use (
                $actor,
                $enrollmentId,
                $studentFeeId,
                $requestedAmount,
                $normalizedPhone,
                $normalizedKey,
                $requestHash,
            ): Payment {
                // Ordre de verrous US-23 : inscription -> paiements -> lignes de frais.
                $lockedEnrollment = Enrollment::query()
                    ->whereKey($enrollmentId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedEnrollment->status === 'cancelled') {
                    throw ValidationException::withMessages([
                        'enrollment_id' => ['Impossible d’initier un paiement sur une inscription annulée.'],
                    ]);
                }

                $pendingAmount = (int) Payment::query()
                    ->where('enrollment_id', $lockedEnrollment->id)
                    ->whereIn('status', [PaymentStatus::Initiated->value, PaymentStatus::Pending->value])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'amount'])
                    ->sum('amount');

                $fees = StudentFee::query()
                    ->where('enrollment_id', $lockedEnrollment->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $availableBalance = $this->computeAvailableBalance($fees, $pendingAmount, $studentFeeId);
                if ($availableBalance <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => ['Aucun solde disponible à régler (inscription soldée ou paiement en cours).'],
                    ]);
                }

                $cappedAmount = min($requestedAmount, $availableBalance);
                if ($cappedAmount > self::MAX_PAYMENT_AMOUNT) {
                    throw ValidationException::withMessages([
                        'amount' => ['Le montant plafonné dépasse la limite maximale autorisée par paiement (2 147 483 647 FCFA).'],
                    ]);
                }

                // L'UUID public est toujours généré côté serveur pour ne jamais exposer la clé client.
                $payment = Payment::create([
                    'uuid' => (string) Str::uuid(),
                    'idempotency_key' => $normalizedKey,
                    'request_hash' => $requestHash,
                    'enrollment_id' => $lockedEnrollment->id,
                    'target_student_fee_id' => $studentFeeId,
                    'method' => 'momo',
                    'amount' => $cappedAmount,
                    'status' => PaymentStatus::Initiated,
                    'payer_phone' => $normalizedPhone,
                    'received_by' => $actor->id,
                ]);

                $this->allocationIntent->record($payment, $studentFeeId);

                return $payment;
            });
        } catch (UniqueConstraintViolationException|QueryException $exception) {
            if ($normalizedKey !== null && $this->isUniqueConstraintViolation($exception)) {
                $existing = $this->findByActorAndKey($actor->id, $normalizedKey);
                if ($existing !== null) {
                    return $this->resolveIdempotentReplay($existing, $requestHash);
                }
            }

            throw $exception;
        }
    }

    /**
     * @param  Collection<int, StudentFee>  $fees
     */
    private function computeAvailableBalance(Collection $fees, int $pendingAmount, ?int $studentFeeId): int
    {
        foreach ($fees as $fee) {
            try {
                $this->allocator->assertConsistentFee($fee);
            } catch (PaymentAllocationException $exception) {
                throw ValidationException::withMessages([
                    'enrollment_id' => [$exception->getMessage()],
                ]);
            }
        }

        if ($studentFeeId !== null) {
            /** @var StudentFee|null $targetFee */
            $targetFee = $fees->firstWhere('id', $studentFeeId);
            if (! $targetFee) {
                throw ValidationException::withMessages([
                    'student_fee_id' => ['Cette ligne de frais n’appartient pas à l’inscription sélectionnée.'],
                ]);
            }

            if ($targetFee->status === StudentFeeStatus::Waived || $targetFee->amount_due <= $targetFee->amount_paid) {
                throw ValidationException::withMessages([
                    'student_fee_id' => ['Cette ligne de frais est déjà soldée ou annulée.'],
                ]);
            }
        }

        $openFeesBalance = (int) $fees
            ->reject(fn (StudentFee $fee) => $fee->status === StudentFeeStatus::Waived)
            ->sum(fn (StudentFee $fee) => max(0, $fee->amount_due - $fee->amount_paid));

        return max(0, $openFeesBalance - $pendingAmount);
    }

    private function dispatchToGateway(Payment $payment): Payment
    {
        try {
            $result = $this->gateway->requestToPay(
                referenceId: $payment->uuid,
                amount: $payment->amount,
                payerPhone: (string) $payment->payer_phone,
                currency: (string) config('momo.currency', 'XOF'),
            );
        } catch (MomoGatewayException $exception) {
            if ($exception->isTransient) {
                $updated = $this->transitionFromInitiated($payment->id, PaymentStatus::Pending);
                $this->schedulePollingIfTransitionedToPending($updated);
                Log::warning('Timeout passerelle MoMo : paiement laissé en pending pour réconciliation.', [
                    'payment_uuid' => $payment->uuid,
                    'error' => $exception->getMessage(),
                ]);

                return $this->loadRelations($updated);
            }

            $latest = $this->transitionFromInitiated($payment->id, PaymentStatus::Failed);
            if ($latest->status === PaymentStatus::Succeeded || $latest->status === PaymentStatus::Refunded) {
                return $this->loadRelations($latest);
            }

            throw $exception;
        }

        if (! $result->accepted) {
            $latest = $this->transitionFromInitiated($payment->id, PaymentStatus::Failed);
            if ($latest->status === PaymentStatus::Succeeded || $latest->status === PaymentStatus::Refunded) {
                return $this->loadRelations($latest);
            }

            throw new MomoGatewayException($result->message ?? 'Demande refusée par la passerelle Mobile Money.');
        }

        $updated = $this->transitionFromInitiated($payment->id, PaymentStatus::Pending, $result->providerRef);
        $this->schedulePollingIfTransitionedToPending($updated);

        return $this->loadRelations($updated);
    }

    private function schedulePollingIfTransitionedToPending(Payment $payment): void
    {
        if ($payment->status === PaymentStatus::Pending && $payment->wasChanged('status')) {
            PollMomoStatus::scheduleFor($payment);
        }
    }

    private function transitionFromInitiated(int $paymentId, PaymentStatus $nextStatus, ?string $providerRef = null): Payment
    {
        return DB::transaction(function () use ($paymentId, $nextStatus, $providerRef): Payment {
            $locked = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();

            // Une réponse réseau tardive ne doit jamais écraser une confirmation
            // ou un dossier de rapprochement déjà ouvert par webhook/polling.
            $hasReconciliation = DB::table('payment_reconciliation_cases')
                ->where('payment_id', $locked->id)
                ->exists();

            if ($locked->status !== PaymentStatus::Initiated || $hasReconciliation) {
                return $locked;
            }

            $attributes = ['status' => $nextStatus];
            if ($nextStatus === PaymentStatus::Pending) {
                $safeRef = $this->sanitizeProviderRef($providerRef, $locked->id);
                if ($safeRef !== null) {
                    $attributes['provider_ref'] = $safeRef;
                }
            }

            $locked->update($attributes);

            return $locked;
        });
    }

    private function sanitizeProviderRef(?string $providerRef, int $paymentId): ?string
    {
        if ($providerRef === null || trim($providerRef) === '') {
            return null;
        }

        if (! VerifiedPaymentEvidence::isStorableText($providerRef) || mb_strlen($providerRef) > 255) {
            return null;
        }

        $alreadyUsed = Payment::query()
            ->where('provider_ref', $providerRef)
            ->whereKeyNot($paymentId)
            ->exists();

        return $alreadyUsed ? null : $providerRef;
    }

    private function findByActorAndKey(int $actorId, string $idempotencyKey): ?Payment
    {
        return Payment::query()
            ->where('received_by', $actorId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    private function resolveIdempotentReplay(Payment $existing, string $requestHash): Payment
    {
        if (! is_string($existing->request_hash) || ! hash_equals($existing->request_hash, $requestHash)) {
            throw new ConflictHttpException(
                'Cette clé d’idempotence a déjà été utilisée pour une demande différente.'
            );
        }

        return $this->loadRelations($existing);
    }

    private function buildRequestHash(
        int $enrollmentId,
        ?int $studentFeeId,
        int $requestedAmount,
        string $normalizedPhone,
    ): string {
        return hash('sha256', (string) json_encode([
            $enrollmentId,
            $studentFeeId,
            $requestedAmount,
            $normalizedPhone,
        ]));
    }

    private function loadRelations(Payment $payment): Payment
    {
        return $payment->fresh(['enrollment.student', 'allocations.studentFee.feeType']);
    }

    private function normalizeIdempotencyKey(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        $trimmed = trim($key);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 255);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return $exception instanceof UniqueConstraintViolationException
            || (string) $exception->getCode() === '23505';
    }
}
