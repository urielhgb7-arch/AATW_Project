<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Cash\ReceiptService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class PaymentReceiptController extends Controller
{
    public function __invoke(Request $request, string $uuid, ReceiptService $service): Response
    {
        $payment = Payment::query()->where('uuid', $uuid)->firstOrFail();
        Gate::authorize('view', $payment);
        $receipt = $service->issue($payment);

        return Pdf::loadView('payments.receipt', ['number' => $receipt->receipt_number, 'receipt' => $receipt->receipt_snapshot])
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false])
            ->download('recu-'.$receipt->receipt_number.'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }
}
