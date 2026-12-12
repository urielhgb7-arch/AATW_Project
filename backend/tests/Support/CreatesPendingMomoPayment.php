<?php

namespace Tests\Support;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Services\Payments\PaymentAllocationIntent;
use Illuminate\Support\Facades\DB;

/**
 * Prépare un paiement MoMo `pending` complet : inscription, frais ouverts et
 * intention d'imputation enregistrée, comme le fait US-17 avant d'appeler
 * l'opérateur. Sans cette intention, `VerifiedMomoPayment` ouvre un
 * rapprochement au lieu de répartir le montant.
 */
trait CreatesPendingMomoPayment
{
    protected function pendingMomoPayment(int $amount = 25000): Payment
    {
        $enrollment = Enrollment::factory()->create();

        StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory()->create(['kind' => 'general'])->id,
            'amount_due' => $amount,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);

        return DB::transaction(function () use ($enrollment, $amount): Payment {
            Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            $payment = Payment::factory()->create([
                'enrollment_id' => $enrollment->id,
                'method' => 'momo',
                'status' => PaymentStatus::Initiated,
                'amount' => $amount,
                'paid_at' => null,
            ]);

            app(PaymentAllocationIntent::class)->record($payment, null);

            $payment->update(['status' => PaymentStatus::Pending]);

            return $payment;
        });
    }
}
