<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcademicYearRequest;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Resources\AcademicYearResource;
use App\Models\AcademicYear;
use App\Services\References\AcademicYearService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AcademicYearController extends Controller
{
    public function index(ReferenceListRequest $request): AnonymousResourceCollection
    {
        return AcademicYearResource::collection(AcademicYear::query()->orderByDesc('start_date')->orderByDesc('id')
            ->paginate($request->perPage())->withQueryString());
    }

    public function store(AcademicYearRequest $request, AcademicYearService $service): JsonResponse
    {
        $year = $service->create($request->validated());

        return response()->json((new AcademicYearResource($year))->resolve(), 201);
    }

    public function show(AcademicYear $academicYear): JsonResponse
    {
        return response()->json((new AcademicYearResource($academicYear))->resolve());
    }

    public function update(AcademicYearRequest $request, AcademicYear $academicYear, AcademicYearService $service): JsonResponse
    {
        $year = $service->update($academicYear->id, $request->validated());

        return response()->json((new AcademicYearResource($year))->resolve());
    }

    public function destroy(AcademicYear $academicYear, AcademicYearService $service): Response
    {
        $service->delete($academicYear->id);

        return response()->noContent();
    }
}
