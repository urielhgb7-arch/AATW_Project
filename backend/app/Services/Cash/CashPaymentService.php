<?php

namespace App\Services\Cash;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Events\PaymentSucceeded;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Payments\PaymentAllocationException;
use App\Services\Payments\PaymentAllocator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class CashPaymentService
{
    public function __construct(private PaymentAllocator $allocator, private ReceiptService $receipts) {}

    public function record(User $actor, array $data): Payment
    {
        $key = strtolower($data['idempotency_key']);
        $target = isset($data['student_fee_id']) ? (int) $data['student_fee_id'] : null;
        $note = $data['note'] ?? null;
        $hash = hash('sha256', json_encode(['cash', (int) $data['enrollment_id'], (int) $data['amount'], $target, $note], JSON_THROW_ON_ERROR));
        if ($prior = $this->find($actor, $key)) {
            return $this->replay($prior, $hash);
        }
        try {
            return DB::transaction(function () use ($actor, $data, $key, $hash, $target, $note): Payment {
                $enrollment = Enrollment::query()->whereKey((int) $data['enrollment_id'])->lockForUpdate()->first();
                if ($enrollment === null || $enrollment->status === 'cancelled') {
                    throw ValidationException::withMessages(['enrollment_id' => 'Inscription introuvable, supprimée ou annulée.']);
                }
                $pending = Payment::query()->where('enrollment_id', $enrollment->id)
                    ->whereIn('status', [PaymentStatus::Initiated->value, PaymentStatus::Pending->value])
                    ->orderBy('id')->lockForUpdate()->get();
                $payment = Payment::query()->create([
                    'uuid' => (string) Str::uuid(), 'idempotency_key' => $key, 'request_hash' => $hash,
                    'enrollment_id' => $enrollment->id, 'target_student_fee_id' => null,
                    'method' => 'cash', 'amount' => (int) $data['amount'], 'status' => PaymentStatus::Initiated,
                    'received_by' => $actor->id, 'cash_note' => $note,
                ]);
                $fees = StudentFee::query()->where('enrollment_id', $enrollment->id)->orderBy('id')->lockForUpdate()->get();
                $balance = 0;
                foreach ($fees as $fee) {
                    $this->allocator->assertConsistentFee($fee);
                    if ($fee->status !== StudentFeeStatus::Waived) {
                        $increment = $fee->amount_due - $fee->amount_paid;
                        if ($balance > 9007199254740991 - $increment) {
                            throw new ServiceUnavailableHttpException(null, 'Solde trop élevé pour une représentation exacte.');
                        }
                        $balance += $increment;
                    }
                }
                if ($target !== null) {
                    $targetFee = $fees->firstWhere('id', $target);
                    if (! $targetFee || $targetFee->status === StudentFeeStatus::Waived || $targetFee->amount_due <= $targetFee->amount_paid) {
                        throw ValidationException::withMessages(['student_fee_id' => 'Ligne ciblée indisponible pour cette inscription.']);
                    }
                }
                if ($target !== null) {
                    $payment->forceFill(['target_student_fee_id' => $target])->save();
                }
                foreach ($pending as $reserved) {
                    if ((int) $reserved->amount < 0) {
                        throw new ServiceUnavailableHttpException(null, 'Réservation incohérente.');
                    }
                    $balance = max(0, $balance - (int) $reserved->amount);
                }
                if ((int) $data['amount'] > $balance) {
                    throw new HttpResponseException(response()->json([
                        'message' => 'Le montant dépasse le solde disponible.',
                        'errors' => ['amount' => ['Le montant dépasse le solde disponible.']],
                        'maximum_payable' => $balance,
                    ], 422));
                }
                $this->allocator->allocate($payment, $target);
                $payment = $payment->fresh();
                $this->receipts->issueLocked($payment);
                $result = $this->load($payment);
                DB::afterCommit(function () use ($result): void {
                    try {
                        event(new PaymentSucceeded($result));
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                });

                return $result;
            }, 3);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23505' && str_contains($e->getMessage(), 'payments_actor_idempotency_unique')) {
                if ($prior = $this->find($actor, $key)) {
                    return $this->replay($prior, $hash);
                }
            }
            throw $e;
        } catch (PaymentAllocationException $e) {
            throw new ServiceUnavailableHttpException(null, 'Les données financières sont incohérentes : encaissement annulé.', $e);
        }
    }

    private function find(User $actor, string $key): ?Payment
    {
        return Payment::query()->where('received_by', $actor->id)->where('idempotency_key', $key)->first();
    }

    private function replay(Payment $payment, string $hash): Payment
    {
        if ($payment->method !== 'cash' || ! is_string($payment->request_hash) || ! hash_equals($payment->request_hash, $hash)) {
            throw new ConflictHttpException('Cette clé d’idempotence a déjà été utilisée pour une autre demande.');
        }

        return $this->load($payment);
    }

    private function load(Payment $payment): Payment
    {
        return $payment->fresh(['enrollment.student', 'allocations.studentFee.feeType']);
    }
}
