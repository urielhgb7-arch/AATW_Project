<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\MobileMoney\MomoConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @brief Webhook de l'opérateur Mobile Money (US-18).
 *
 * Route publique, protégée uniquement par la signature HMAC SHA-256 du corps
 * brut (`X-Momo-Signature`). Le contenu du webhook n'est jamais cru : le
 * statut est revérifié auprès de la passerelle avant tout changement.
 *
 * Réponse 200 dans tous les cas d'un paiement déjà final : l'opérateur peut
 * réémettre le même appel sans effet de bord.
 */
class MomoWebhookController extends Controller
{
    public function __construct(
        private readonly MomoConfirmationService $confirmation,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $rawPayload = $request->getContent();
        $signature = (string) $request->header('X-Momo-Signature', '');

        // Le secret vide est refusé par la passerelle : aucun webhook anonyme.
        if (! $this->confirmation->verifySignature($rawPayload, $signature)) {
            abort(401, 'Signature Mobile Money invalide.');
        }

        $payload = json_decode($rawPayload, true);

        if (! is_array($payload) || ! is_string($payload['external_id'] ?? null)) {
            abort(422, 'Charge utile Mobile Money invalide.');
        }

        $payment = Payment::query()->where('uuid', $payload['external_id'])->first();

        if (! $payment) {
            abort(404, 'Paiement introuvable pour cette référence.');
        }

        $confirmed = $this->confirmation->confirmFromGateway($payment);

        return response()->json([
            'status' => 'received',
            'payment_status' => $confirmed->status->value,
        ]);
    }
}
