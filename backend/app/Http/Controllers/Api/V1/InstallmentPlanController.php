<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\InstallmentPlanRequest;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Resources\InstallmentPlanResource;
use App\Models\InstallmentPlan;
use App\Services\Fees\InstallmentPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class InstallmentPlanController extends Controller
{
    public function index(ReferenceListRequest $request): AnonymousResourceCollection
    {
        $query = InstallmentPlan::query()->orderBy('academic_year_id')->orderBy('level')->orderBy('rank');
        if ($request->validated('academic_year_id') !== null) {
            $query->where('academic_year_id', $request->validated('academic_year_id'));
        }
        if ($request->validated('level') !== null) {
            $query->where('level', $request->validated('level'));
        }

        return InstallmentPlanResource::collection($query->paginate($request->perPage())->withQueryString());
    }

    public function store(InstallmentPlanRequest $request, InstallmentPlanService $service): JsonResponse
    {
        $data = $request->validated();
        $plans = $service->replace((int) $data['academic_year_id'], $data['level'], $data['installments']);

        return response()->json(['data' => InstallmentPlanResource::collection($plans)->resolve()], 201);
    }

    public function destroy(InstallmentPlan $installmentPlan, InstallmentPlanService $service): Response
    {
        $service->delete($installmentPlan->id, $installmentPlan->academic_year_id);

        return response()->noContent();
    }
}
