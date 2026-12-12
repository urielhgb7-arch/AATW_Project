<?php

namespace App\Services\Refunds;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayException;
use App\Services\MobileMoney\MomoTransactionStatus;
use App\Services\Notifications\PaymentNotifier;
use App\Services\Payments\PaymentAllocationException;
use App\Services\Payments\PaymentAllocator;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/**
 * Circuit des remboursements (US-26) : demandé → approuvé ou refusé → traité.
 *
 * Ordre des verrous (US-23) : inscription, paiement, lignes de frais par
 * identifiant croissant, puis le remboursement lui-même. Aucun appel réseau
 * n'est fait sous verrou : la vérification opérateur d'un remboursement MoMo
 * a lieu avant la transaction.
 *
 * Effet du traitement (voir docs/us/US-26.md) :
 * - les allocations historiques sont conservées ;
 * - le montant est retiré des lignes touchées par le paiement, de la dernière
 *   allocation vers la première (ordre déterministe, recalculable à partir du
 *   total déjà remboursé) ;
 * - le statut de chaque ligne est recalculé ;
 * - le paiement passe en `refunded` quand il est intégralement remboursé.
 */
final class RefundService
{
    /** Statuts qui réservent une part du paiement. */
    private const RESERVING = [RefundStatus::Requested, RefundStatus::Approved, RefundStatus::Processed];

    public function __construct(
        private readonly PaymentAllocator $allocator,
        private readonly MobileMoneyGateway $gateway,
        private readonly PaymentNotifier $notifier,
    ) {}

    public function request(User $actor, string $paymentUuid, int $amount, string $reason): Refund
    {
        $payment = Payment::query()->where('uuid', strtolower($paymentUuid))->first();
        if ($payment === null) {
            throw ValidationException::withMessages(['payment_uuid' => 'Paiement introuvable.']);
        }

        return DB::transaction(function () use ($actor, $payment, $amount, $reason): Refund {
            $payment = $this->lockPayment($payment);
            if ($payment->status !== PaymentStatus::Succeeded) {
                throw ValidationException::withMessages(['payment_uuid' => 'Seul un paiement réussi et non intégralement remboursé peut être remboursé.']);
            }

            $refundable = $this->refundable($payment);
            if ($amount > $refundable) {
                throw ValidationException::withMessages([
                    'amount' => "Le montant dépasse ce qui reste remboursable sur ce paiement ({$refundable} FCFA).",
                ]);
            }

            return Refund::query()->create([
                'payment_id' => $payment->id,
                'amount' => $amount,
                'reason' => $reason,
                'status' => RefundStatus::Requested,
                'requested_by' => $actor->id,
            ]);
        }, 3);
    }

    public function approve(User $actor, Refund $refund): Refund
    {
        return DB::transaction(function () use ($actor, $refund): Refund {
            $this->lockPayment($refund->payment()->firstOrFail());
            $refund = $this->lockRefund($refund);
            if ($refund->status !== RefundStatus::Requested) {
                throw new ConflictHttpException('Seule une demande en attente peut être approuvée.');
            }
            if ((int) $refund->requested_by === (int) $actor->id) {
                throw new AccessDeniedHttpException('L’auteur d’une demande ne peut pas l’approuver.');
            }

            $refund->forceFill(['status' => RefundStatus::Approved, 'approved_by' => $actor->id])->save();

            return $refund;
        }, 3);
    }

    public function reject(User $actor, Refund $refund, string $reason): Refund
    {
        return DB::transaction(function () use ($refund, $reason): Refund {
            $this->lockPayment($refund->payment()->firstOrFail());
            $refund = $this->lockRefund($refund);
            if ($refund->status !== RefundStatus::Requested) {
                throw new ConflictHttpException('Seule une demande en attente peut être refusée.');
            }

            $refund->forceFill(['status' => RefundStatus::Rejected, 'rejection_reason' => $reason])->save();

            return $refund;
        }, 3);
    }

    public function process(User $actor, Refund $refund, string $providerRef): Refund
    {
        $refund->refresh();
        if ($refund->status === RefundStatus::Processed) {
            return $this->replay($refund, $providerRef);
        }
        if ($refund->status !== RefundStatus::Approved) {
            throw new ConflictHttpException('Seul un remboursement approuvé peut être traité.');
        }

        $payment = $refund->payment()->firstOrFail();
        if ($payment->method === 'momo') {
            // Hors transaction et hors verrou : appel réseau vers l'opérateur.
            $this->assertMomoTransfer($refund, $providerRef);
        }

        $processed = DB::transaction(function () use ($refund, $payment, $providerRef): array {
            $payment = $this->lockPayment($payment);
            $fees = StudentFee::query()
                ->where('enrollment_id', $payment->enrollment_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $refund = $this->lockRefund($refund);

            if ($refund->status === RefundStatus::Processed) {
                return [$this->replay($refund, $providerRef), false];
            }
            if ($refund->status !== RefundStatus::Approved) {
                throw new ConflictHttpException('Seul un remboursement approuvé peut être traité.');
            }
            if ($payment->status !== PaymentStatus::Succeeded) {
                throw new ConflictHttpException('Le paiement n’est plus remboursable.');
            }

            $allocations = PaymentAllocation::query()
                ->where('payment_id', $payment->id)
                ->orderBy('id')
                ->get();
            $paymentAmount = (int) $payment->amount;
            if ((int) $allocations->sum('amount') !== $paymentAmount) {
                throw new ConflictHttpException('La répartition du paiement est incomplète ; un rapprochement est nécessaire.');
            }

            $alreadyRefunded = (int) Refund::query()
                ->where('payment_id', $payment->id)
                ->where('status', RefundStatus::Processed)
                ->sum('amount');
            $amount = (int) $refund->amount;
            if ($alreadyRefunded + $amount > $paymentAmount) {
                throw new ConflictHttpException('Le remboursement dépasse ce qui reste remboursable sur le paiement.');
            }

            foreach ($this->plan($allocations, $alreadyRefunded, $amount) as $feeId => $portion) {
                $fee = $fees->get($feeId);
                if ($fee === null) {
                    throw new ConflictHttpException('Une ligne du paiement n’appartient plus à son inscription.');
                }
                $this->debit($fee, $portion);
            }

            if ($alreadyRefunded + $amount === $paymentAmount) {
                $payment->forceFill(['status' => PaymentStatus::Refunded])->save();
            }

            $refund->forceFill([
                'status' => RefundStatus::Processed,
                'provider_ref' => $providerRef,
                'processed_at' => now(),
            ])->save();

            return [$refund, true];
        }, 3);

        [$refund, $isNew] = $processed;
        if ($isNew) {
            try {
                $this->notifier->refundProcessed($refund);
            } catch (Throwable $e) {
                // Le remboursement est enregistré : un échec d'envoi ne l'annule pas.
                Log::warning('Notification de remboursement non envoyée.', ['refund_id' => $refund->id, 'error' => $e->getMessage()]);
            }
        }

        return $refund;
    }

    /** Montant restant remboursable : payé moins les demandes en cours ou traitées. */
    private function refundable(Payment $payment): int
    {
        $reserved = (int) Refund::query()
            ->where('payment_id', $payment->id)
            ->whereIn('status', array_map(fn (RefundStatus $s) => $s->value, self::RESERVING))
            ->sum('amount');

        return max(0, (int) $payment->amount - $reserved);
    }

    /**
     * Ventilation déterministe : les remboursements traités consomment les
     * allocations de la plus récente à la plus ancienne. Les `$skip` premiers
     * francs ont déjà été retirés par les remboursements antérieurs.
     *
     * @return array<int, int> montant à retirer par ligne de frais
     */
    private function plan($allocations, int $skip, int $amount): array
    {
        $plan = [];
        foreach ($allocations->sortByDesc('id') as $allocation) {
            $available = (int) $allocation->amount;
            $consumed = min($skip, $available);
            $skip -= $consumed;
            $available -= $consumed;
            if ($available <= 0) {
                continue;
            }
            $portion = min($available, $amount);
            $feeId = (int) $allocation->student_fee_id;
            $plan[$feeId] = ($plan[$feeId] ?? 0) + $portion;
            $amount -= $portion;
            if ($amount === 0) {
                break;
            }
        }
        if ($amount !== 0) {
            throw new ConflictHttpException('Le remboursement ne peut pas être ventilé sur les lignes du paiement.');
        }
        ksort($plan);

        return $plan;
    }

    private function debit(StudentFee $fee, int $portion): void
    {
        try {
            $this->allocator->assertConsistentFee($fee);
        } catch (PaymentAllocationException $e) {
            throw new ServiceUnavailableHttpException(null, 'Une ligne de frais est incohérente ; remboursement suspendu.');
        }
        if ($fee->status === StudentFeeStatus::Waived || (int) $fee->amount_paid < $portion) {
            throw new ConflictHttpException('Le solde d’une ligne ne permet pas ce remboursement.');
        }

        $paid = (int) $fee->amount_paid - $portion;
        $due = (int) $fee->amount_due;
        $dueDate = $fee->due_date?->toDateString();
        $late = $dueDate !== null && $dueDate < BusinessDate::today();
        $status = match (true) {
            $paid === $due => StudentFeeStatus::Paid,
            $late => StudentFeeStatus::Overdue,
            $paid === 0 => StudentFeeStatus::Pending,
            default => StudentFeeStatus::Partial,
        };

        $fee->forceFill(['amount_paid' => $paid, 'status' => $status])->save();
    }

    private function replay(Refund $refund, string $providerRef): Refund
    {
        if ($refund->provider_ref !== $providerRef) {
            throw new ConflictHttpException('Ce remboursement a déjà été traité avec une autre référence.');
        }

        return $refund;
    }

    private function assertMomoTransfer(Refund $refund, string $providerRef): void
    {
        try {
            $status = $this->gateway->getTransactionStatus($providerRef);
        } catch (MomoGatewayException) {
            throw new ServiceUnavailableHttpException(null, 'Opérateur Mobile Money injoignable ; réessayer plus tard.');
        }
        if ($status->status !== MomoTransactionStatus::SUCCESSFUL) {
            throw new ConflictHttpException('Le transfert Mobile Money n’est pas confirmé par l’opérateur.');
        }
        if ($status->amount !== null && $status->amount !== (int) $refund->amount) {
            throw new ConflictHttpException('Le montant du transfert ne correspond pas au remboursement.');
        }
    }

    private function lockPayment(Payment $payment): Payment
    {
        Enrollment::withTrashed()->whereKey($payment->enrollment_id)->lockForUpdate()->first();
        $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
        if ($locked === null || (int) $locked->enrollment_id !== (int) $payment->enrollment_id) {
            throw new ConflictHttpException('Le paiement a changé pendant l’opération.');
        }

        return $locked;
    }

    private function lockRefund(Refund $refund): Refund
    {
        return Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
    }
}
