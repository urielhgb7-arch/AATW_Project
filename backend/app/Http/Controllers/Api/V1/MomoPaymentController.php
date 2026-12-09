<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\InitiateMomoPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\MobileMoney\MomoGatewayException;
use App\Services\MobileMoney\MomoPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * @brief Endpoints d'initiation et de suivi des paiements Mobile Money (US-17).
 */
class MomoPaymentController extends Controller
{
    public function __construct(
        private readonly MomoPaymentService $paymentService,
    ) {}

    /**
     * @brief Initie un paiement MoMo (`POST /api/v1/payments/momo`) et renvoie `202` ou `502`.
     *
     * @param  InitiateMomoPaymentRequest  $request  Requête validée et autorisée.
     * @return JsonResponse Paiement créé (`202`) ou erreur masquée (`502`).
     */
    public function store(InitiateMomoPaymentRequest $request): JsonResponse
    {
        try {
            $payment = $this->paymentService->initiate(
                actor: $request->user(),
                enrollmentId: (int) $request->validated('enrollment_id'),
                requestedAmount: (int) $request->validated('amount'),
                payerPhone: (string) $request->validated('payer_phone'),
                studentFeeId: $request->validated('student_fee_id') !== null
                    ? (int) $request->validated('student_fee_id')
                    : null,
                idempotencyKey: $request->header('Idempotency-Key'),
            );
        } catch (MomoGatewayException $exception) {
            // Ne jamais exposer le corps d'erreur brut du fournisseur au navigateur.
            Log::error('Échec passerelle MoMo lors de l’initiation.', [
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Le service Mobile Money est momentanément indisponible.',
            ], 502);
        }

        return (new PaymentResource($payment))->response()->setStatusCode(202);
    }

    /**
     * @brief Retourne l'état courant d'un paiement pour le polling (`GET /api/v1/payments/{uuid}`).
     *
     * @param  Request  $request  Requête HTTP authentifiée.
     * @param  string  $uuid  UUID public du paiement.
     * @return PaymentResource Ressource JSON du paiement.
     */
    public function show(Request $request, string $uuid): PaymentResource
    {
        $payment = Payment::with(['enrollment.student', 'allocations.studentFee.feeType'])
            ->where('uuid', $uuid)
            ->firstOrFail();

        $this->paymentService->assertCanViewPayment($request->user(), $payment);

        return new PaymentResource($payment);
    }
}
