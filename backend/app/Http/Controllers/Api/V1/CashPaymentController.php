<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CashPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Services\Cash\CashPaymentService;
use Illuminate\Http\JsonResponse;

final class CashPaymentController extends Controller
{
    public function store(CashPaymentRequest $request, CashPaymentService $service): JsonResponse
    {
        $payment = $service->record($request->user(), $request->validated());

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }
}
