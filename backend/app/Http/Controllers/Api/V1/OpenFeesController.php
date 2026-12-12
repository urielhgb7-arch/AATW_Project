<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OpenFeesRequest;
use App\Services\Stats\OpenFeesService;
use Illuminate\Http\JsonResponse;

final class OpenFeesController extends Controller
{
    public function __invoke(OpenFeesRequest $request, OpenFeesService $service): JsonResponse
    {
        return response()->json($service->report($request->filters()));
    }
}
