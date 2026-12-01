<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ValueError;

final class PaymentAllocator
{
    public function __construct(private readonly PaymentAllocationOrder $order) {}

    /**
     * For non-MoMo payments: accept cash only after checking the available
     * balance. MoMo callers must use VerifiedMomoPayment instead. No external
     * call belongs inside this transaction.
     *
     * @return Collection<int, PaymentAllocation>
     *
     * @throws PaymentAllocationException
     */
    public function allocate(Payment $payment, ?int $targetStudentFeeId = null, ?string $providerRef = null): Collection
    {
        return $this->allocateInternal($payment, $targetStudentFeeId, $providerRef, null);
    }

    /**
     * Low-level entry point for VerifiedMomoPayment after a server-side lookup.
     * Constructing evidence alone does not prove its provenance.
     *
     * @return Collection<int, PaymentAllocation>
     *
     * @throws PaymentAllocationException
     */
    public function allocateVerifiedMomo(Payment $payment, VerifiedPaymentEvidence $evidence): Collection
    {
        return $this->allocateInternal($payment, null, filled($evidence->providerRef) ? $evidence->providerRef : null, $evidence);
    }

    /** @return Collection<int, PaymentAllocation> */
    private function allocateInternal(Payment $payment, ?int $targetStudentFeeId, ?string $providerRef, ?VerifiedPaymentEvidence $evidence): Collection
    {
        $paymentId = $payment->getKey();
        $enrollmentId = $payment->getAttribute('enrollment_id');
        if ($paymentId === null || $enrollmentId === null) {
            throw new PaymentAllocationException('invalid_payment', 'Le paiement et son inscription doivent être enregistrés.');
        }

        return DB::transaction(function () use ($paymentId, $enrollmentId, $targetStudentFeeId, $providerRef, $evidence): Collection {
            $enrollment = Enrollment::withTrashed()->whereKey($enrollmentId)->lockForUpdate()->first();
            $lockedPayment = Payment::query()->whereKey($paymentId)->lockForUpdate()->first();
            if ($enrollment === null || $lockedPayment === null || (int) $lockedPayment->enrollment_id !== (int) $enrollmentId) {
                throw new PaymentAllocationException('invalid_enrollment', 'Le paiement ne correspond plus à son inscription.');
            }

            $fees = StudentFee::query()
                ->where('enrollment_id', $enrollment->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $existing = PaymentAllocation::query()
                ->where('payment_id', $lockedPayment->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (DB::table('payment_reconciliation_cases')->where('payment_id', $lockedPayment->id)->exists()) {
                throw new PaymentAllocationException('reconciliation_required', 'Ce paiement est réservé au rapprochement ; aucune imputation automatique n’est autorisée.');
            }
            if ($lockedPayment->method === 'momo' && $evidence === null) {
                throw new PaymentAllocationException('verified_confirmation_required', 'Un paiement MoMo doit être confirmé par une vérification serveur auprès de l’opérateur.');
            }
            if ($evidence !== null && ($issue = $evidence->issueFor($lockedPayment)) !== null) {
                throw new PaymentAllocationException($issue, 'La preuve opérateur ne correspond pas au paiement verrouillé.');
            }

            try {
                $paymentStatus = $lockedPayment->status;
            } catch (ValueError) {
                throw new PaymentAllocationException('invalid_payment_status', 'Le statut du paiement est incohérent.');
            }

            $amount = (int) $lockedPayment->amount;
            if ($amount <= 0) {
                throw new PaymentAllocationException('invalid_amount', 'Le montant du paiement doit être strictement positif.');
            }

            if (in_array($paymentStatus, [PaymentStatus::Succeeded, PaymentStatus::Refunded], true)) {
                $this->assertCompleteAllocation($existing, $fees, $amount);

                return $existing;
            }
            if (! in_array($paymentStatus, [PaymentStatus::Initiated, PaymentStatus::Pending], true)) {
                throw new PaymentAllocationException('terminal_payment', 'Le paiement est déjà dans un état final incompatible.');
            }
            if ($existing->isNotEmpty()) {
                throw new PaymentAllocationException('incomplete_allocation', 'Une répartition existe sur un paiement non confirmé.');
            }
            if ($enrollment->trashed() || $enrollment->status === 'cancelled') {
                throw new PaymentAllocationException('invalid_enrollment', 'L’inscription est supprimée ou annulée.');
            }

            $targetStudentFeeId = $this->persistedTarget($lockedPayment, $targetStudentFeeId);
            $feeTypes = FeeType::query()
                ->whereIn('id', $fees->pluck('fee_type_id')->unique()->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($fees as $fee) {
                $feeType = $feeTypes->get($fee->fee_type_id);
                if ($feeType === null || ! in_array($feeType->kind, ['registration', 'tuition', 'general'], true)) {
                    throw new PaymentAllocationException('invalid_fee_type', 'La nature d’une ligne de frais est incohérente.');
                }
                $fee->setRelation('feeType', $feeType);
                $this->assertConsistentFee($fee);
            }

            if ($targetStudentFeeId !== null) {
                $target = $fees->firstWhere('id', $targetStudentFeeId);
                if ($target === null || $target->status === StudentFeeStatus::Waived || $target->amount_paid >= $target->amount_due) {
                    throw new PaymentAllocationException('target_unavailable', 'La ligne ciblée est introuvable, exonérée ou soldée.');
                }
            }

            $remaining = $amount;
            $plan = [];
            foreach ($this->order->sort($fees, $targetStudentFeeId) as $fee) {
                if ($fee->status === StudentFeeStatus::Waived || $fee->amount_due <= $fee->amount_paid) {
                    continue;
                }

                $allocated = min($remaining, $fee->amount_due - $fee->amount_paid);
                if ($allocated > 0) {
                    $plan[] = [$fee, $allocated];
                    $remaining -= $allocated;
                }
                if ($remaining === 0) {
                    break;
                }
            }
            if ($remaining !== 0) {
                throw new PaymentAllocationException('insufficient_balance', 'Le solde ouvert ne couvre pas entièrement le paiement.');
            }

            $today = CarbonImmutable::now('Africa/Porto-Novo')->toDateString();
            $created = collect();
            foreach ($plan as [$fee, $allocated]) {
                $paid = $fee->amount_paid + $allocated;
                $dueDate = $fee->due_date?->toDateString();
                $status = $paid === $fee->amount_due
                    ? StudentFeeStatus::Paid
                    : ($dueDate !== null && $dueDate < $today ? StudentFeeStatus::Overdue : StudentFeeStatus::Partial);

                $fee->forceFill(['amount_paid' => $paid, 'status' => $status])->save();
                $created->push(PaymentAllocation::query()->create([
                    'payment_id' => $lockedPayment->id,
                    'student_fee_id' => $fee->id,
                    'amount' => $allocated,
                ]));
            }

            $lockedPayment->forceFill([
                'status' => PaymentStatus::Succeeded,
                'paid_at' => $lockedPayment->paid_at ?? now(),
                'provider_ref' => $providerRef ?? $lockedPayment->provider_ref,
            ])->save();

            return $created;
        }, 3);
    }

    private function persistedTarget(Payment $payment, ?int $provided): ?int
    {
        $recorded = in_array($payment->getAttribute('allocation_intent_recorded'), [true, 1, '1', 't'], true);
        if (! $recorded) {
            if ($payment->method === 'momo') {
                throw new PaymentAllocationException('intent_unknown', 'L’intention MoMo n’a pas été conservée avant l’envoi ; un rapprochement est nécessaire.');
            }

            return $provided;
        }

        $snapshot = $payment->getAttribute('allocation_target_snapshot');
        $snapshot = $snapshot === null ? null : (int) $snapshot;
        if ($provided !== null && $provided !== $snapshot) {
            throw new PaymentAllocationException('target_mismatch', 'La cible ne correspond pas à l’intention enregistrée.');
        }

        // US-17's nullable FK can be cleared when a target is deleted. The
        // immutable snapshot distinguishes this from a deliberate auto payment.
        if (array_key_exists('target_student_fee_id', $payment->getAttributes())) {
            $liveTarget = $payment->getAttribute('target_student_fee_id');
            $liveTarget = $liveTarget === null ? null : (int) $liveTarget;
            if ($snapshot !== $liveTarget) {
                $reason = $snapshot !== null && $liveTarget === null ? 'target_unavailable' : 'target_mismatch';
                throw new PaymentAllocationException($reason, 'La cible courante ne correspond plus à l’intention initiale.');
            }
        }

        return $snapshot;
    }

    /**
     * @param  Collection<int, PaymentAllocation>  $allocations
     * @param  Collection<int, StudentFee>  $fees
     */
    private function assertCompleteAllocation(Collection $allocations, Collection $fees, int $amount): void
    {
        $feeIds = $fees->modelKeys();
        $total = 0;
        foreach ($allocations as $allocation) {
            $allocated = (int) $allocation->amount;
            if (! in_array((int) $allocation->student_fee_id, $feeIds, true)
                || $allocated <= 0 || $allocated > $amount - $total) {
                throw new PaymentAllocationException('incomplete_allocation', 'La répartition existante est incohérente.');
            }
            $total += $allocated;
        }

        if ($total !== $amount) {
            throw new PaymentAllocationException('incomplete_allocation', 'Le paiement final ne possède pas une répartition complète.');
        }
    }

    /** Read-only validation; callers making a payment decision must serialize on the enrollment. */
    public function assertConsistentFee(StudentFee $fee): void
    {
        try {
            $status = $fee->status;
        } catch (ValueError) {
            throw new PaymentAllocationException('invalid_fee_status', 'Le statut d’une ligne de frais est incohérent.');
        }

        $due = (int) $fee->amount_due;
        $paid = (int) $fee->amount_paid;
        if ($due < 0 || $paid < 0 || $paid > $due
            || ($status === StudentFeeStatus::Paid && $paid !== $due)
            || ($status === StudentFeeStatus::Waived && $paid !== 0)
            || ($status === StudentFeeStatus::Pending && $paid !== 0)
            || ($status === StudentFeeStatus::Partial && ($paid === 0 || $paid >= $due))
            || ($status === StudentFeeStatus::Overdue && $paid >= $due)) {
            throw new PaymentAllocationException('invalid_fee_balance', 'Le solde ou le statut d’une ligne de frais est incohérent.');
        }
    }
}
