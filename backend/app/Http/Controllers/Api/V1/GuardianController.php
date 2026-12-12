<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardianInputRequest;
use App\Http\Requests\GuardianListRequest;
use App\Http\Resources\GuardianResource;
use App\Models\Guardian;
use App\Services\Guardians\GuardianActivation;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class GuardianController extends Controller
{
    public function index(GuardianListRequest $request): JsonResponse
    {
        $query = Guardian::query();
        if (($term = $request->validated('q')) !== null) {
            $query->whereRaw("(strpos(lower(full_name), lower(?)) > 0 OR strpos(lower(coalesce(email, '')), lower(?)) > 0 OR strpos(coalesce(phone_momo, ''), ?) > 0)", [$term, $term, $term]);
        }
        $page = $query->orderBy('id')->paginate((int) $request->validated('per_page', 20));

        return response()->json(['data' => GuardianResource::collection($page->getCollection())->resolve($request),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function store(GuardianInputRequest $request, GuardianActivation $activation): JsonResponse
    {
        try {
            [$guardian, $token] = DB::transaction(function () use ($request, $activation): array {
                $guardian = Guardian::query()->create($request->validated());
                $token = $guardian->email ? $activation->createAccount($guardian, $guardian->email) : null;

                return [$guardian->refresh(), $token];
            });
        } catch (QueryException $e) {
            $this->phoneConflict($e);
        }
        $data = (new GuardianResource($guardian))->resolve($request);
        $data['activation_delivery'] = $token ? $activation->deliver($guardian, $token) : 'not_applicable';

        return response()->json($data, 201);
    }

    public function show(Request $request, Guardian $guardian): JsonResponse
    {
        $this->authorize('view', $guardian);

        return response()->json((new GuardianResource($guardian))->resolve($request));
    }

    public function update(GuardianInputRequest $request, Guardian $guardian, GuardianActivation $activation): JsonResponse
    {
        try {
            [$guardian, $token] = DB::transaction(function () use ($guardian, $request, $activation): array {
                $locked = Guardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail();
                $values = $request->validated();
                // A change to the login address requires a dedicated verified flow, not silent reassignment.
                if ($locked->user_id && array_key_exists('email', $values) && $values['email'] !== $locked->email) {
                    throw new ConflictHttpException('Modification de l’e-mail d’un compte lié non disponible.');
                }
                $locked->update($values);
                $token = ! $locked->user_id && $locked->email ? $activation->createAccount($locked, $locked->email) : null;

                return [$locked, $token];
            });
        } catch (QueryException $e) {
            $this->phoneConflict($e);
        }
        $data = (new GuardianResource($guardian))->resolve($request);
        if ($token) {
            $data['activation_delivery'] = $activation->deliver($guardian, $token);
        }

        return response()->json($data);
    }

    public function destroy(Guardian $guardian): Response
    {
        $this->authorize('delete', $guardian);
        DB::transaction(function () use ($guardian): void {
            $locked = Guardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            if ($locked->students()->withTrashed()->exists() || $locked->notificationLogs()->exists() || $locked->user_id) {
                throw new ConflictHttpException('Suppression refusée : enfant, historique ou compte associé.');
            }
            $locked->delete();
        }, 3);

        return response()->noContent();
    }

    private function phoneConflict(QueryException $e): never
    {
        if ($e->getCode() === '23505' && str_contains($e->getMessage(), 'guardians_phone_momo_unique')) {
            throw ValidationException::withMessages(['phone_momo' => 'Ce numéro est déjà utilisé.']);
        }
        throw $e;
    }
}
