<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FeeScheduleRequest;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Resources\FeeScheduleResource;
use App\Models\FeeSchedule;
use App\Support\ReferenceDatabaseErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class FeeScheduleController extends Controller
{
    public function index(ReferenceListRequest $request): AnonymousResourceCollection
    {
        $query = FeeSchedule::query()->with('feeType')->orderBy('level')->orderBy('id');
        if ($request->validated('academic_year_id') !== null) {
            $query->where('academic_year_id', $request->validated('academic_year_id'));
        }
        if ($request->validated('level') !== null) {
            $query->where('level', $request->validated('level'));
        }

        return FeeScheduleResource::collection($query->paginate($request->perPage())->withQueryString());
    }

    public function store(FeeScheduleRequest $request): JsonResponse
    {
        $schedule = ReferenceDatabaseErrors::handle(fn () => FeeSchedule::query()->create($request->validated()));

        return response()->json((new FeeScheduleResource($schedule->load('feeType')))->resolve(), 201);
    }

    public function update(FeeScheduleRequest $request, FeeSchedule $feeSchedule): JsonResponse
    {
        // Existing student_fees and payments are snapshots; changing a schedule must not rewrite them.
        ReferenceDatabaseErrors::handle(fn () => $feeSchedule->update($request->validated()));

        return response()->json((new FeeScheduleResource($feeSchedule->refresh()->load('feeType')))->resolve());
    }

    public function destroy(FeeSchedule $feeSchedule): Response
    {
        ReferenceDatabaseErrors::handle(fn () => $feeSchedule->delete());

        return response()->noContent();
    }
}
