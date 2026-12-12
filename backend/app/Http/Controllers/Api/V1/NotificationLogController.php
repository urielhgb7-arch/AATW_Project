<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListNotificationLogsRequest;
use App\Http\Resources\NotificationLogResource;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * @brief Historique des notifications envoyées (story US-39).
 *
 * Route réservée aux rôles `admin` et `accountant` (voir `routes/api.php`) :
 * l'accès est donc contrôlé par le middleware, pas par le contrôleur.
 *
 * La liste est paginée, triée du plus récent au plus ancien et filtrable par
 * parent, canal et période, conformément au schéma `NotificationLog` du
 * contrat OpenAPI (le parent est exposé à plat via `guardian_name`).
 */
class NotificationLogController extends Controller
{
    public function index(ListNotificationLogsRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $logs = NotificationLog::query()
            ->with('guardian:id,full_name')
            ->when(
                isset($filters['guardian_id']),
                fn (Builder $query) => $query->where('guardian_id', $filters['guardian_id']),
            )
            ->when(
                isset($filters['channel']),
                fn (Builder $query) => $query->where('channel', $filters['channel']),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                isset($filters['template_key']),
                fn (Builder $query) => $query->where('template_key', $filters['template_key']),
            )
            ->when(
                isset($filters['from']),
                fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']),
            )
            ->when(
                isset($filters['to']),
                fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']),
            )
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $term = '%'.mb_strtolower((string) $filters['q']).'%';

                $query->whereHas('guardian', fn (Builder $guardian) => $guardian
                    ->whereRaw('LOWER(full_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$term]));
            })
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => NotificationLogResource::collection($logs->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
                'last_page' => $logs->lastPage(),
            ],
        ]);
    }
}
