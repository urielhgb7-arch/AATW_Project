<?php

namespace App\Services\Cash;

use App\Enums\PaymentStatus;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class ReceiptService
{
    /** The caller must hold enrollment and payment locks, in that order. */
    public function issueLocked(Payment $payment): Payment
    {
        if ($payment->status !== PaymentStatus::Succeeded) {
            throw new ConflictHttpException('Aucun reçu pour un paiement non réussi.');
        }
        if ($payment->receipt_number !== null) {
            if (! is_array($payment->receipt_snapshot)) {
                throw new ServiceUnavailableHttpException(null, 'Données du reçu indisponibles.');
            }

            return $payment;
        }
        if ($payment->paid_at === null) {
            throw new ServiceUnavailableHttpException(null, 'Date du paiement indisponible : reçu non créé.');
        }
        $payment->load(['enrollment.student.guardians', 'allocations.studentFee.feeType', 'receivedBy']);
        if ($payment->allocations->isEmpty()
            || $payment->allocations->contains(fn ($allocation) => $allocation->studentFee === null
                || (int) $allocation->studentFee->enrollment_id !== (int) $payment->enrollment_id
                || (int) $allocation->amount <= 0)
            || (int) $payment->allocations->sum('amount') !== (int) $payment->amount) {
            throw new ServiceUnavailableHttpException(null, 'Répartition du paiement incohérente : reçu non créé.');
        }
        $year = (int) $payment->paid_at->copy()->timezone(BusinessDate::TIMEZONE)->format('Y');
        DB::table('receipt_counters')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
        $counter = DB::table('receipt_counters')->where('year', $year)->lockForUpdate()->first();
        $number = (int) $counter->last_number + 1;
        if ($number > 999999) {
            throw new ServiceUnavailableHttpException(null, 'Numérotation des reçus épuisée pour cette année.');
        }
        DB::table('receipt_counters')->where('year', $year)->update(['last_number' => $number]);
        $student = $payment->enrollment?->student;
        $snapshot = [
            'student' => $student ? trim($student->first_name.' '.$student->last_name) : null,
            'guardians' => $student ? $student->guardians->pluck('full_name')->values()->all() : [],
            'cashier' => $payment->method === 'cash' ? $payment->receivedBy?->name : null,
            'paid_at' => $payment->paid_at->copy()->timezone(BusinessDate::TIMEZONE)->format('d/m/Y H:i'),
            'amount' => $payment->amount,
            'method' => $payment->method,
            'allocations' => $payment->allocations->map(fn ($a) => [
                'label' => $a->studentFee?->feeType?->label,
                'amount' => $a->amount,
            ])->values()->all(),
        ];
        $payment->forceFill(['receipt_number' => sprintf('%04d-%06d', $year, $number), 'receipt_snapshot' => $snapshot])->save();

        return $payment;
    }

    public function issue(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment): Payment {
            Enrollment::withTrashed()->whereKey($payment->enrollment_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            return $this->issueLocked($locked);
        }, 3);
    }
}
