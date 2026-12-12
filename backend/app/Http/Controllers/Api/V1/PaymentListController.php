<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentListRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

final class PaymentListController extends Controller
{
    public function __invoke(PaymentListRequest $request): JsonResponse
    {
        $values = $request->validated();
        $user = $request->user();
        $query = Payment::query()->with(['enrollment.student', 'allocations.studentFee.feeType']);
        if (! $user->hasAnyRole(['admin', 'accountant', 'secretary'])) {
            $guardianId = $user->guardian?->id;
            $query->whereHas('enrollment.student.guardians', fn ($q) => $q->whereKey($guardianId));
        }
        if (isset($values['q'])) {
            $term = $values['q'];
            $query->whereHas('enrollment.student', fn ($q) => $q->whereRaw(
                "(strpos(lower(concat_ws(' ', students.first_name, students.last_name)), lower(?)) > 0
                OR strpos(lower(concat_ws(' ', students.last_name, students.first_name)), lower(?)) > 0
                OR strpos(lower(students.matricule), lower(?)) > 0)",
                [$term, $term, $term],
            ));
        }
        foreach (['status', 'method'] as $field) {
            if (isset($values[$field])) {
                $query->where($field, $values[$field]);
            }
        }
        if (isset($values['class_id'])) {
            $query->whereHas('enrollment', fn ($q) => $q->where('class_id', $values['class_id']));
        }
        if (isset($values['from'])) {
            $query->where('created_at', '>=', CarbonImmutable::createFromFormat('!Y-m-d', $values['from'], BusinessDate::TIMEZONE)->utc());
        }
        if (isset($values['to'])) {
            $query->where('created_at', '<', CarbonImmutable::createFromFormat('!Y-m-d', $values['to'], BusinessDate::TIMEZONE)->addDay()->utc());
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($values['per_page'] ?? 20);

        return response()->json([
            'data' => PaymentResource::collection($page->getCollection())->resolve($request),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
