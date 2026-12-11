<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCashPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Services\Payments\PaymentAllocationException;
use App\Services\Payments\PaymentAllocator;
use App\Services\Payments\ReceiptNumberGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CashPaymentController extends Controller
{
    public function __construct(
        private readonly PaymentAllocator $allocator,
        private readonly ReceiptNumberGenerator $receiptNumbers,
    ) {}

    public function store(StoreCashPaymentRequest $request): JsonResponse
    {
        $actor = $request->user();
        $enrollmentId = (int) $request->validated('enrollment_id');
        $amount = (int) $request->validated('amount');
        $targetStudentFeeId = $request->validated('student_fee_id') !== null
            ? (int) $request->validated('student_fee_id')
            : null;
        $idempotencyKey = $this->normalizeIdempotencyKey($request->header('Idempotency-Key'));
        $requestHash = hash('sha256', implode('|', [
            'cash',
            $enrollmentId,
            $targetStudentFeeId ?? '',
            $amount,
            (string) $request->validated('payer_phone', ''),
        ]));

        if ($idempotencyKey !== null) {
            $existing = Payment::query()
                ->where('received_by', $actor->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Cette clé d’idempotence a déjà été utilisée avec une requête différente.'],
                    ]);
                }

                return (new PaymentResource($this->loadPayment($existing)))->response();
            }
        }

        $enrollment = Enrollment::with('student.guardians')->findOrFail($enrollmentId);
        $this->authorize('createCash', [Payment::class, $enrollment]);

        try {
            $payment = DB::transaction(function () use (
                $actor,
                $enrollment,
                $amount,
                $targetStudentFeeId,
                $idempotencyKey,
                $requestHash,
            ): Payment {
                $payment = Payment::create([
                    'uuid' => (string) Str::uuid(),
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $requestHash,
                    'enrollment_id' => $enrollment->id,
                    'target_student_fee_id' => $targetStudentFeeId,
                    'method' => 'cash',
                    'amount' => $amount,
                    'status' => PaymentStatus::Pending,
                    'payer_phone' => null,
                    'received_by' => $actor->id,
                ]);

                $this->allocator->allocate($payment, $targetStudentFeeId);

                $payment->refresh();

                $year = (int) now()->format('Y');
                $receiptNumber = $this->receiptNumbers->next($year);
                $payment->forceFill([
                    'receipt_year' => $year,
                    'receipt_number' => $receiptNumber,
                ])->save();

                return $payment;
            });
        } catch (PaymentAllocationException $exception) {
            if ($exception->reason === 'insufficient_balance') {
                $maxAmount = $this->maxAllocatableAmount($enrollmentId, $targetStudentFeeId);

                return response()->json([
                    'message' => $exception->getMessage(),
                    'max_amount' => $maxAmount,
                ], 422);
            }

            throw ValidationException::withMessages([
                'amount' => [$exception->getMessage()],
            ]);
        }

        return (new PaymentResource($this->loadPayment($payment)))->response()->setStatusCode(201);
    }

    public function receipt(Request $request, string $uuid): Response
    {
        $payment = Payment::with(['enrollment.student', 'allocations.studentFee.feeType', 'receivedBy'])
            ->where('uuid', $uuid)
            ->firstOrFail();

        $this->authorize('view', $payment);

        if (! $payment->receipt_number) {
            abort(404, 'Reçu indisponible pour ce paiement.');
        }

        $pdf = app('dompdf.wrapper');
        $pdf->loadView('payments.receipt', [
            'payment' => $payment,
            'student' => $payment->enrollment?->student,
            'allocations' => $payment->allocations,
            'receivedBy' => $payment->receivedBy,
        ]);

        $filename = 'recu-'.str_replace(['/', '\\'], '-', $payment->receipt_number).'.pdf';

        return $pdf->download($filename);
    }

    private function loadPayment(Payment $payment): Payment
    {
        return $payment->load(['enrollment.student', 'allocations.studentFee.feeType']);
    }

    private function maxAllocatableAmount(int $enrollmentId, ?int $targetStudentFeeId): int
    {
        $fees = DB::table('student_fees')
            ->where('enrollment_id', $enrollmentId)
            ->where('status', '!=', 'waived')
            ->get(['id', 'amount_due', 'amount_paid']);

        return (int) $fees->sum(fn ($fee) => max(0, (int) $fee->amount_due - (int) $fee->amount_paid));
    }

    private function normalizeIdempotencyKey(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        $trimmed = trim($key);

        return $trimmed === '' ? null : $trimmed;
    }
}
