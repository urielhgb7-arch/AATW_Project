<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OverdueSearchRequest;
use App\Services\Stats\OverdueStatsService;
use Illuminate\Http\JsonResponse;

final class OverdueStatsController extends Controller
{
    public function __invoke(OverdueSearchRequest $request, OverdueStatsService $service): JsonResponse
    {
        return response()->json($service->report($request->filters()));
    }
}
