<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RefundDecisionRequest;
use App\Http\Requests\RefundListRequest;
use App\Http\Requests\RefundStoreRequest;
use App\Http\Resources\RefundResource;
use App\Models\Refund;
use App\Services\Refunds\RefundService;
use Illuminate\Http\JsonResponse;

/** US-26 : circuit des remboursements. Les rôles sont filtrés dans routes/api.php. */
final class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refunds) {}

    public function index(RefundListRequest $request): JsonResponse
    {
        $values = $request->validated();
        $user = $request->user();
        $query = Refund::query()->with(['payment:id,uuid', 'requestedBy:id,name', 'approvedBy:id,name']);
        if (! $user->hasAnyRole(['admin', 'accountant'])) {
            // Parent : uniquement les remboursements des paiements de ses enfants.
            $guardianId = $user->guardian?->id;
            $query->whereHas('payment.enrollment.student.guardians', fn ($q) => $q->whereKey($guardianId));
        }
        if (isset($values['status'])) {
            $query->where('status', $values['status']);
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($values['per_page'] ?? 20);

        return response()->json([
            'data' => RefundResource::collection($page->getCollection())->resolve($request),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(RefundStoreRequest $request): JsonResponse
    {
        $values = $request->validated();
        $refund = $this->refunds->request($request->user(), $values['payment_uuid'], (int) $values['amount'], $values['reason']);

        return (new RefundResource($refund))->response()->setStatusCode(201);
    }

    public function approve(RefundDecisionRequest $request, Refund $refund): RefundResource
    {
        return new RefundResource($this->refunds->approve($request->user(), $refund));
    }

    public function reject(RefundDecisionRequest $request, Refund $refund): RefundResource
    {
        return new RefundResource($this->refunds->reject($request->user(), $refund, $request->validated('reason')));
    }

    public function process(RefundDecisionRequest $request, Refund $refund): RefundResource
    {
        return new RefundResource($this->refunds->process($request->user(), $refund, $request->validated('provider_ref')));
    }
}
