<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Events\PaymentReconciliationRequired;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The caller MUST obtain SUCCESSFUL directly from the operator before calling.
 * No network call, notification or other external effect occurs under locks.
 */
final class VerifiedMomoPayment
{
    public function __construct(private readonly PaymentAllocator $allocator) {}

    public function confirm(Payment $payment, VerifiedPaymentEvidence $evidence): VerifiedPaymentResult
    {
        $paymentId = $payment->getKey();
        $enrollmentId = $payment->getAttribute('enrollment_id');
        if ($paymentId === null || $enrollmentId === null) {
            throw new PaymentAllocationException('invalid_payment', 'Le paiement et son inscription doivent être enregistrés.');
        }

        return DB::transaction(function () use ($paymentId, $enrollmentId, $evidence): VerifiedPaymentResult {
            $enrollment = Enrollment::withTrashed()->whereKey($enrollmentId)->lockForUpdate()->first();
            $locked = Payment::query()->whereKey($paymentId)->lockForUpdate()->first();
            if ($enrollment === null || $locked === null || (int) $locked->enrollment_id !== (int) $enrollmentId) {
                throw new PaymentAllocationException('invalid_enrollment', 'Le paiement ne correspond plus à son inscription.');
            }

            $case = DB::table('payment_reconciliation_cases')->where('payment_id', $locked->id)->first();
            $evidenceIssue = $evidence->issueFor($locked);
            if ($case !== null) {
                $this->recordObservation((int) $case->id, $evidenceIssue ?? $case->reason, $evidence);

                return new VerifiedPaymentResult($locked, VerifiedPaymentResult::RECONCILIATION, (int) $case->id);
            }

            if ($evidenceIssue !== null) {
                return $this->requireReconciliation($locked, $evidenceIssue, $evidence);
            }

            $wasFinal = in_array($locked->getRawOriginal('status'), [PaymentStatus::Succeeded->value, PaymentStatus::Refunded->value], true);
            try {
                // Nested transaction = savepoint: a domain rejection leaves no
                // credit, but allows the outer transaction to retain the proof.
                $this->allocator->allocateVerifiedMomo($locked, $evidence);
            } catch (PaymentAllocationException $exception) {
                return $this->requireReconciliation($locked, $exception->reason, $evidence);
            } catch (UniqueConstraintViolationException $exception) {
                if ($exception->index !== 'payments_provider_ref_unique') {
                    throw $exception;
                }

                return $this->requireReconciliation($locked, 'provider_reference_conflict', $evidence);
            }

            return new VerifiedPaymentResult(
                $locked->fresh(),
                $wasFinal ? VerifiedPaymentResult::REPLAY : VerifiedPaymentResult::ALLOCATED,
            );
        }, 3);
    }

    private function requireReconciliation(Payment $payment, string $reason, VerifiedPaymentEvidence $evidence): VerifiedPaymentResult
    {
        $previousStatus = (string) $payment->getRawOriginal('status');
        $caseId = (int) DB::table('payment_reconciliation_cases')->insertGetId([
            'payment_id' => $payment->id,
            'reason' => $reason,
            'previous_payment_status' => $previousStatus,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordObservation($caseId, $reason, $evidence);

        // A confirmed upstream success must not be represented as a new local
        // failure. Keep completed/refunded history intact; others await review.
        if ($payment->method === 'momo' && hash_equals((string) $payment->uuid, $evidence->referenceId)
            && in_array($previousStatus, [PaymentStatus::Initiated->value, PaymentStatus::Failed->value, PaymentStatus::Cancelled->value], true)) {
            $payment->forceFill(['status' => PaymentStatus::Pending])->save();
        }

        $uuid = (string) $payment->uuid;
        DB::afterCommit(function () use ($caseId, $uuid, $reason): void {
            // The open case is durable even if the process stops before this
            // best-effort alert. Operations must monitor the case table too.
            try {
                Log::critical('Succès MoMo à rapprocher.', ['case_id' => $caseId, 'payment_uuid' => $uuid, 'reason' => $reason]);
                event(new PaymentReconciliationRequired($caseId, $uuid, $reason));
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return new VerifiedPaymentResult($payment, VerifiedPaymentResult::RECONCILIATION, $caseId);
    }

    private function recordObservation(int $caseId, string $reason, VerifiedPaymentEvidence $evidence): void
    {
        $rawText = $evidence->rawTextBase64();
        $fingerprint = hash('sha256', json_encode([$reason, $rawText, $evidence->amount], JSON_THROW_ON_ERROR));
        DB::table('payment_reconciliation_observations')->insertOrIgnore([
            'case_id' => $caseId,
            'fingerprint' => $fingerprint,
            'reason' => $reason,
            'operator_reference' => $this->databaseText($evidence->referenceId),
            'operator_status' => 'SUCCESSFUL',
            'provider_ref' => $this->databaseText($evidence->providerRef),
            'reported_amount' => $evidence->amount,
            'reported_currency' => $this->databaseText($evidence->currency),
            'raw_text_base64' => json_encode($rawText, JSON_THROW_ON_ERROR),
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function databaseText(?string $value): ?string
    {
        return VerifiedPaymentEvidence::isStorableText($value)
            ? $value
            : '[Octets non textuels : consulter raw_text_base64]';
    }
}
