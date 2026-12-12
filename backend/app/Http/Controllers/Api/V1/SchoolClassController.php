<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Requests\SchoolClassRequest;
use App\Http\Resources\SchoolClassResource;
use App\Models\SchoolClass;
use App\Services\References\SchoolClassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SchoolClassController extends Controller
{
    public function index(ReferenceListRequest $request): AnonymousResourceCollection
    {
        $query = SchoolClass::query()->withCount('enrollments')->orderBy('name')->orderBy('id');
        if ($request->validated('academic_year_id') !== null) {
            $query->where('academic_year_id', $request->validated('academic_year_id'));
        }
        if ($request->validated('level') !== null) {
            $query->where('level', $request->validated('level'));
        }

        return SchoolClassResource::collection($query->paginate($request->perPage())->withQueryString());
    }

    public function store(SchoolClassRequest $request, SchoolClassService $service): JsonResponse
    {
        $class = $service->create($request->validated())->loadCount('enrollments');

        return response()->json((new SchoolClassResource($class))->resolve(), 201);
    }

    public function show(SchoolClass $schoolClass): JsonResponse
    {
        return response()->json((new SchoolClassResource($schoolClass->loadCount('enrollments')))->resolve());
    }

    public function update(SchoolClassRequest $request, SchoolClass $schoolClass, SchoolClassService $service): JsonResponse
    {
        $class = $service->update($schoolClass->id, $request->validated());

        return response()->json((new SchoolClassResource($class))->resolve());
    }

    public function destroy(SchoolClass $schoolClass, SchoolClassService $service): Response
    {
        $service->delete($schoolClass->id);

        return response()->noContent();
    }
}
