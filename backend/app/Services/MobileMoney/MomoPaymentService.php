<?php

namespace App\Services\MobileMoney;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Models\User;
use App\Policies\PaymentPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @brief Orchestre l'initiation sécurisée des paiements Mobile Money (US-17).
 *
 * Garantit côté serveur le contrôle d'accès, le verrouillage contre les doubles
 * paiements en cours (`pending`), l'idempotence stricte par hash de requête et
 * la distinction entre timeout réseau et refus explicite.
 */
class MomoPaymentService
{
    public function __construct(
        private readonly MobileMoneyGateway $gateway,
        private readonly PaymentPolicy $policy,
    ) {}

    /**
     * @brief Crée un paiement `initiated` puis sollicite la passerelle pour passer à `pending`.
     *
     * @param  User  $actor  Utilisateur authentifié initiant le paiement.
     * @param  int  $enrollmentId  Identifiant de l'inscription ciblée.
     * @param  int  $requestedAmount  Montant demandé en FCFA (plafonné au solde disponible).
     * @param  string  $payerPhone  Numéro Mobile Money du payeur.
     * @param  int|null  $studentFeeId  Ligne de frais prioritaire optionnelle.
     * @param  string|null  $idempotencyKey  Clé d'idempotence fournie par le client.
     * @return Payment Paiement créé ou rejoué par idempotence.
     *
     * @throws AuthorizationException|ConflictHttpException|ValidationException|MomoGatewayException
     */
    public function initiate(
        User $actor,
        int $enrollmentId,
        int $requestedAmount,
        string $payerPhone,
        ?int $studentFeeId = null,
        ?string $idempotencyKey = null,
    ): Payment {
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
                // Verrou pessimiste sur l'inscription pour sérialiser les paiements parallèles.
                $lockedEnrollment = Enrollment::with('studentFees')
                    ->whereKey($enrollmentId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedEnrollment->status === 'cancelled') {
                    throw ValidationException::withMessages([
                        'enrollment_id' => ['Impossible d’initier un paiement sur une inscription annulée.'],
                    ]);
                }

                $availableBalance = $this->computeAvailableBalance($lockedEnrollment, $studentFeeId);
                if ($availableBalance <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => ['Aucun solde disponible à régler (inscription soldée ou paiement en cours).'],
                    ]);
                }

                // L'UUID public est toujours généré côté serveur pour ne jamais exposer la clé client.
                return Payment::create([
                    'uuid' => (string) Str::uuid(),
                    'idempotency_key' => $normalizedKey,
                    'request_hash' => $requestHash,
                    'enrollment_id' => $lockedEnrollment->id,
                    'target_student_fee_id' => $studentFeeId,
                    'method' => 'momo',
                    'amount' => min($requestedAmount, $availableBalance),
                    'status' => PaymentStatus::Initiated,
                    'payer_phone' => $normalizedPhone,
                    'received_by' => $actor->id,
                ]);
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

    private function computeAvailableBalance(Enrollment $enrollment, ?int $studentFeeId): int
    {
        if ($studentFeeId !== null) {
            /** @var StudentFee|null $targetFee */
            $targetFee = $enrollment->studentFees->firstWhere('id', $studentFeeId);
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

        $openFeesBalance = (int) $enrollment->studentFees
            ->reject(fn (StudentFee $fee) => $fee->status === StudentFeeStatus::Waived)
            ->sum(fn (StudentFee $fee) => max(0, $fee->amount_due - $fee->amount_paid));

        // Déduit les paiements déjà en attente pour éviter qu'un double appel parallèle ne provoque un trop-perçu.
        $pendingAmount = (int) Payment::query()
            ->where('enrollment_id', $enrollment->id)
            ->whereIn('status', [PaymentStatus::Initiated->value, PaymentStatus::Pending->value])
            ->sum('amount');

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
                $payment->update(['status' => PaymentStatus::Pending]);
                Log::warning('Timeout passerelle MoMo : paiement laissé en pending pour réconciliation.', [
                    'payment_uuid' => $payment->uuid,
                    'error' => $exception->getMessage(),
                ]);

                return $this->loadRelations($payment);
            }

            $payment->update(['status' => PaymentStatus::Failed]);
            throw $exception;
        }

        if (! $result->accepted) {
            $payment->update(['status' => PaymentStatus::Failed]);
            throw new MomoGatewayException($result->message ?? 'Demande refusée par la passerelle Mobile Money.');
        }

        $payment->update([
            'status' => PaymentStatus::Pending,
            'provider_ref' => $result->providerRef,
        ]);

        return $this->loadRelations($payment);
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
