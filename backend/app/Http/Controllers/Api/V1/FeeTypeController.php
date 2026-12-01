<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FeeTypeRequest;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Resources\FeeTypeResource;
use App\Models\FeeType;
use App\Services\References\FeeTypeService;
use App\Support\ReferenceDatabaseErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class FeeTypeController extends Controller
{
    public function index(ReferenceListRequest $request): AnonymousResourceCollection
    {
        return FeeTypeResource::collection(FeeType::query()->orderBy('code')->orderBy('id')
            ->paginate($request->perPage())->withQueryString());
    }

    public function store(FeeTypeRequest $request): JsonResponse
    {
        $type = ReferenceDatabaseErrors::handle(fn () => FeeType::query()->create($request->validated()));

        return response()->json((new FeeTypeResource($type))->resolve(), 201);
    }

    public function update(FeeTypeRequest $request, FeeType $feeType): JsonResponse
    {
        ReferenceDatabaseErrors::handle(fn () => $feeType->update($request->validated()));

        return response()->json((new FeeTypeResource($feeType->refresh()))->resolve());
    }

    public function destroy(FeeType $feeType, FeeTypeService $service): Response
    {
        $service->delete($feeType->id);

        return response()->noContent();
    }
}
