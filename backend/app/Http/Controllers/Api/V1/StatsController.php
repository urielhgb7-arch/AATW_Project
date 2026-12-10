<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StatsRequest;
use App\Services\Stats\StatsService;
use Illuminate\Http\JsonResponse;

final class StatsController extends Controller
{
    public function overview(StatsRequest $request, StatsService $service): JsonResponse
    {
        return response()->json($service->balances($request->filters())['overview']);
    }

    public function collectionByClass(StatsRequest $request, StatsService $service): JsonResponse
    {
        return response()->json(['data' => $service->balances($request->filters())['classes']]);
    }

    public function timeline(StatsRequest $request, StatsService $service): JsonResponse
    {
        return response()->json($service->timeline($request->filters()));
    }
}
