<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListNotificationLogsRequest;
use App\Http\Resources\NotificationLogResource;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Historique des notifications envoyées (story US-39).
 *
 * Le comptable et l'administrateur voient tout ; un parent ne voit que les
 * messages adressés à ses propres enfants. La liste est paginée et filtrable
 * par parent, canal, statut, type de message et période.
 */
class NotificationLogController extends Controller
{
    private const FULL_ACCESS_ROLES = ['admin', 'accountant'];

    private const PARENT_ROLE = 'guardian';

    public function index(ListNotificationLogsRequest $request): AnonymousResourceCollection
    {
        $query = NotificationLog::query()->with('guardian');

        $this->applyAccessScope($query, $request->user());

        $this->applyFilters($query, $request);

        return NotificationLogResource::collection(
            $query->latest('id')->paginate($request->integer('per_page', 25))->withQueryString()
        );
    }

    private function applyAccessScope(Builder $query, mixed $user): void
    {
        $role = (string) ($user->role ?? '');

        if ($role === self::PARENT_ROLE) {
            $query->whereHas(
                'guardian',
                fn (Builder $guardian) => $guardian->where('user_id', $user->id),
            );

            return;
        }

        if (! in_array($role, self::FULL_ACCESS_ROLES, true)) {
            abort(403, 'Vous n’avez pas accès à l’historique des notifications.');
        }
    }

    private function applyFilters(Builder $query, ListNotificationLogsRequest $request): void
    {
        $query
            ->when(
                $request->filled('guardian_id'),
                fn (Builder $q) => $q->where('guardian_id', $request->integer('guardian_id')),
            )
            ->when(
                $request->filled('channel'),
                fn (Builder $q) => $q->where('channel', $request->string('channel')->toString()),
            )
            ->when(
                $request->filled('status'),
                fn (Builder $q) => $q->where('status', $request->string('status')->toString()),
            )
            ->when(
                $request->filled('template_key'),
                fn (Builder $q) => $q->where('template_key', $request->string('template_key')->toString()),
            )
            ->when(
                $request->filled('from'),
                fn (Builder $q) => $q->where('created_at', '>=', $request->date('from')->startOfDay()),
            )
            ->when(
                $request->filled('to'),
                fn (Builder $q) => $q->where('created_at', '<=', $request->date('to')->endOfDay()),
            )
            ->when($request->filled('q'), function (Builder $q) use ($request): void {
                $term = '%'.mb_strtolower($request->string('q')->toString()).'%';

                $q->whereHas('guardian', fn (Builder $guardian) => $guardian
                    ->whereRaw('LOWER(full_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$term]));
            });
    }
}
