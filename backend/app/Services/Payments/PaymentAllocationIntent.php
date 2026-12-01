<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/** Persists even a deliberate absence of target before an external request. */
final class PaymentAllocationIntent
{
    /**
     * Call in the payment-creation transaction, after locking the enrollment
     * and before invoking the operator. Both null and a specific ID are intents.
     */
    public function record(Payment $payment, ?int $targetStudentFeeId): void
    {
        if ($payment->getKey() === null || ($targetStudentFeeId !== null && $targetStudentFeeId <= 0)) {
            throw new PaymentAllocationException('invalid_intent', 'L’intention de paiement est invalide.');
        }

        $connection = DB::connection($payment->getConnectionName());
        if ($connection->transactionLevel() === 0) {
            throw new PaymentAllocationException('intent_requires_transaction', 'L’intention doit être enregistrée dans la transaction de création du paiement.');
        }

        $updated = $connection->table('payments')
            ->where('id', $payment->getKey())
            ->where('status', PaymentStatus::Initiated->value)
            ->where('allocation_intent_recorded', false)
            ->update([
                'allocation_target_snapshot' => $targetStudentFeeId,
                'allocation_intent_recorded' => true,
            ]);

        if ($updated !== 1) {
            $stored = $connection->table('payments')->where('id', $payment->getKey())->lockForUpdate()->first();
            $recorded = $stored !== null && in_array($stored->allocation_intent_recorded, [true, 1, '1', 't'], true);
            $target = $stored?->allocation_target_snapshot;
            $target = $target === null ? null : (int) $target;
            if (! $recorded || $target !== $targetStudentFeeId) {
                throw new PaymentAllocationException('intent_conflict', 'L’intention est absente, tardive ou différente de celle déjà enregistrée.');
            }
        }

        $payment->setAttribute('allocation_target_snapshot', $targetStudentFeeId);
        $payment->setAttribute('allocation_intent_recorded', true);
        $payment->syncOriginalAttributes(['allocation_target_snapshot', 'allocation_intent_recorded']);
    }
}
