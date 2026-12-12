<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnrollmentStoreRequest;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Resources\EnrollmentResource;
use App\Http\Resources\StudentFeeResource;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Fees\FeeGenerator;
use App\Services\Fees\GeneralFeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class EnrollmentController extends Controller
{
    public function index(ReferenceListRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Enrollment::class);

        $query = Enrollment::query()
            ->with(['studentFees', 'optionalFeeTypes'])
            ->orderByDesc('id');

        if ($request->validated('academic_year_id') !== null) {
            $query->where('academic_year_id', $request->validated('academic_year_id'));
        }

        return EnrollmentResource::collection($query->paginate($request->perPage())->withQueryString());
    }

    public function store(EnrollmentStoreRequest $request, GeneralFeeService $generalFeeService): JsonResponse
    {
        $this->authorize('create', Enrollment::class);

        $validated = $request->validated();

        $enrollment = DB::transaction(function () use ($validated, $generalFeeService): Enrollment {
            // Serialize enrollment creation with a student's archive operation.
            if (! Student::query()->whereKey($validated['student_id'])->where('status', '!=', 'archived')->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['student_id' => 'Élève introuvable ou archivé.']);
            }
            $enrollment = Enrollment::query()->create([
                'student_id' => $validated['student_id'],
                'academic_year_id' => $validated['academic_year_id'],
                'class_id' => $validated['class_id'],
                'status' => 'pending',
                'discount_amount' => $validated['discount_amount'] ?? 0,
                'enrolled_at' => null,
            ]);

            $generalFeeService->selectOptionalFees(
                $enrollment,
                $validated['optional_fee_type_ids'] ?? [],
            );

            return $enrollment->load(['studentFees', 'optionalFeeTypes']);
        });

        return response()->json((new EnrollmentResource($enrollment))->resolve(), 201);
    }

    public function show(Enrollment $enrollment): JsonResponse
    {
        $this->authorize('view', $enrollment);

        return response()->json(
            (new EnrollmentResource($enrollment->load(['studentFees', 'optionalFeeTypes'])))->resolve()
        );
    }

    /** US-15 : relevé des frais (dû, payé, reste, statut par ligne). Mêmes droits que la consultation. */
    public function statement(Enrollment $enrollment): JsonResponse
    {
        $this->authorize('view', $enrollment);
        $enrollment->load(['studentFees.feeType', 'optionalFeeTypes']);
        $lines = $enrollment->studentFees->sortBy([['due_date', 'asc'], ['id', 'asc']])->values();
        $totals = ['due' => 0, 'paid' => 0, 'remaining' => 0, 'overdue' => 0];
        $payload = [];
        foreach ($lines as $fee) {
            $line = (new StudentFeeResource($fee))->resolve();
            $remaining = max(0, (int) $fee->amount_due - (int) $fee->amount_paid);
            $status = $line['status'];
            $label = (string) ($fee->feeType?->label ?? 'Frais');
            $line['label'] = $fee->installment_rank === null ? $label : $label.' — tranche '.$fee->installment_rank;
            $line['remaining'] = $status === 'waived' ? 0 : $remaining;
            $payload[] = $line;
            if ($status === 'waived') {
                continue;
            }
            $totals['due'] += (int) $fee->amount_due;
            $totals['paid'] += (int) $fee->amount_paid;
            $totals['remaining'] += $remaining;
            if ($status === 'overdue') {
                $totals['overdue'] += $remaining;
            }
        }

        return response()->json([
            'enrollment' => (new EnrollmentResource($enrollment))->resolve(),
            'lines' => $payload,
            'totals' => $totals,
        ]);
    }

    public function confirm(Enrollment $enrollment, FeeGenerator $feeGenerator): JsonResponse
    {
        $this->authorize('confirm', $enrollment);

        $result = DB::transaction(function () use ($enrollment, $feeGenerator): array {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'cancelled') {
                throw new ConflictHttpException('Une inscription annulée ne peut pas être confirmée.');
            }

            if ($locked->status === 'confirmed') {
                return [
                    'enrollment' => $locked->load(['studentFees', 'optionalFeeTypes']),
                    'fees' => $locked->studentFees()->whereNotNull('installment_rank')->get(),
                ];
            }

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => ['Seule une inscription en attente peut être confirmée.'],
                ]);
            }

            $fees = $feeGenerator->generate($locked);
            $locked->forceFill(['status' => 'confirmed'])->save();

            return [
                'enrollment' => $locked->fresh()->load(['studentFees', 'optionalFeeTypes']),
                'fees' => $fees,
            ];
        });

        return response()->json([
            'enrollment' => (new EnrollmentResource($result['enrollment']))->resolve(),
            'student_fees' => StudentFeeResource::collection($result['fees'])->resolve(),
        ]);
    }
}
