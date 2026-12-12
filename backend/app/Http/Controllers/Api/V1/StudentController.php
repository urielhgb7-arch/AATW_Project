<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentInputRequest;
use App\Http\Requests\StudentListRequest;
use App\Http\Resources\EnrollmentResource;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StudentController extends Controller
{
    private function scopedQuery()
    {
        return Student::query()->addSelect(['current_class' => DB::table('enrollments as e')
            ->select('c.name')->join('classes as c', 'c.id', '=', 'e.class_id')
            ->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->whereColumn('e.student_id', 'students.id')->where('y.is_current', true)
            ->whereNull('e.deleted_at')->where('e.status', '!=', 'cancelled')
            ->orderByDesc('e.id')->limit(1)]);
    }

    public function index(StudentListRequest $request): JsonResponse
    {
        $query = $this->scopedQuery();
        $user = $request->user();
        if (! $user->hasRole(['admin', 'accountant', 'secretary'], 'web')) {
            $guardianId = $user->guardian?->id;
            $query->whereHas('guardians', fn ($q) => $q->whereKey($guardianId));
        }
        if (($term = $request->validated('q')) !== null) {
            $query->whereRaw("(strpos(lower(concat_ws(' ', students.first_name, students.last_name)), lower(?)) > 0 OR strpos(lower(concat_ws(' ', students.last_name, students.first_name)), lower(?)) > 0 OR strpos(lower(students.matricule), lower(?)) > 0)", [$term, $term, $term]);
        }
        if ($request->validated('class_id') !== null) {
            $query->whereHas('enrollments', fn ($q) => $q->where('class_id', $request->validated('class_id'))->where('status', '!=', 'cancelled'));
        }
        $page = $query->orderBy('students.id')->paginate((int) $request->validated('per_page', 20));

        return response()->json(['data' => StudentResource::collection($page->getCollection())->resolve($request),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function store(StudentInputRequest $request): JsonResponse
    {
        $values = $request->validated();
        $values['matricule'] ??= 'MAT-'.Str::uuid();
        try {
            $student = Student::query()->create($values);
        } catch (QueryException $e) {
            $this->translateMatriculeConflict($e);
        }

        return response()->json((new StudentResource($this->scopedQuery()->findOrFail($student->id)))->resolve($request), 201);
    }

    public function show(Request $request, Student $student): JsonResponse
    {
        $this->authorize('view', $student);
        if (! $request->user()->hasRole(['admin', 'accountant', 'secretary'], 'web')) {
            abort_unless($request->user()->guardian && $student->guardians()->whereKey($request->user()->guardian->id)->exists(), 403);
        }
        $student = $this->scopedQuery()->findOrFail($student->id);
        $student->load(['guardians', 'enrollments.studentFees', 'enrollments.optionalFeeTypes']);
        $guardians = $student->guardians;
        if (! $request->user()->hasRole(['admin', 'accountant', 'secretary'], 'web')) {
            $guardians = $guardians->where('id', $request->user()->guardian?->id);
        }
        $data = (new StudentResource($student))->resolve($request);
        $data['guardians'] = $guardians->map(fn ($g) => ['id' => $g->id, 'full_name' => $g->full_name,
            'phone_momo' => $g->phone_momo, 'email' => $g->email, 'email_notifications' => (bool) $g->email_notifications, 'user_id' => $g->user_id,
            'relationship' => $g->pivot->relationship, 'is_payer' => (bool) $g->pivot->is_payer])->values();
        $data['enrollments'] = EnrollmentResource::collection($student->enrollments)->resolve($request);

        return response()->json($data);
    }

    public function update(StudentInputRequest $request, Student $student): JsonResponse
    {
        try {
            DB::transaction(function () use ($student, $request): void {
                $locked = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
                $locked->update($request->validated());
            });
        } catch (QueryException $e) {
            $this->translateMatriculeConflict($e);
        }

        return response()->json((new StudentResource($this->scopedQuery()->findOrFail($student->id)))->resolve($request));
    }

    public function destroy(Student $student): Response
    {
        $this->authorize('delete', $student);
        DB::transaction(function () use ($student): void {
            $locked = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            // Preserve existing financial relationships until all history readers support archived students.
            if ($locked->enrollments()->withTrashed()->exists()) {
                throw new ConflictHttpException('Archivage impossible : une inscription historique est associée à cet élève.');
            }
            $locked->forceFill(['status' => 'archived'])->save();
            $locked->delete();
        });

        return response()->noContent();
    }

    private function translateMatriculeConflict(QueryException $e): never
    {
        if ($e->getCode() === '23505' && str_contains($e->getMessage(), 'students_matricule_unique')) {
            throw ValidationException::withMessages(['matricule' => 'Ce matricule est déjà utilisé.']);
        }
        throw $e;
    }
}
