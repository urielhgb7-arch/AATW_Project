<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * US-42 : cloche de notifications.
 *
 * Relit les notifications in-app déjà enregistrées par le canal `database`
 * de Laravel (US-29) dans la table `notifications`. Le suivi d'envoi reste
 * dans `notification_logs` (canal `in_app`, US-39) : aucun second stockage.
 */
final class MyNotificationController extends Controller
{
    private const LIMIT = 20;

    public function index(Request $request): JsonResponse
    {
        $request->validate(['unread' => ['sometimes', 'in:true,false,1,0']]);
        $user = $request->user();
        $query = $user->notifications()->latest()->limit(self::LIMIT);
        if (in_array($request->query('unread'), ['true', '1'], true)) {
            $query->whereNull('read_at');
        }
        $notifications = $query->get();
        $uuids = $this->paymentUuids($notifications);

        return response()->json([
            'data' => $notifications->map(fn (DatabaseNotification $n) => $this->present($n, $uuids))->values(),
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request, string $id): Response
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return response()->noContent();
    }

    /** @return array<int, string> uuid par identifiant de paiement */
    private function paymentUuids(Collection $notifications): array
    {
        $ids = $notifications->pluck('data.payment_id')->filter(fn ($id) => is_int($id))->unique()->values();

        return $ids->isEmpty() ? [] : Payment::query()->whereIn('id', $ids)->pluck('uuid', 'id')->all();
    }

    private function present(DatabaseNotification $notification, array $uuids): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $student = (string) ($data['student'] ?? 'votre enfant');
        $amount = isset($data['amount']) && is_int($data['amount']) ? Money::format($data['amount']) : null;
        [$title, $body] = match ($data['type'] ?? null) {
            'payment_succeeded' => ['Paiement confirmé', "Paiement de {$amount} reçu pour {$student}."],
            'payment_failed' => ['Paiement échoué', "Le paiement de {$amount} pour {$student} n'a pas abouti."],
            'refund_processed' => ['Remboursement effectué', "Un remboursement de {$amount} a été traité pour {$student}."],
            default => ['Notification', (string) ($data['message'] ?? '')],
        };
        $paymentId = $data['payment_id'] ?? null;
        $link = is_int($paymentId) && isset($uuids[$paymentId]) ? '/payments/'.$uuids[$paymentId] : null;

        return [
            'id' => $notification->id,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
