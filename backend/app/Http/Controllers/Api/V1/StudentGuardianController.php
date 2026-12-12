<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AttachGuardianRequest;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StudentGuardianController extends Controller
{
    public function __invoke(AttachGuardianRequest $request, Student $student, StudentController $students): JsonResponse
    {
        $values = $request->validated();
        DB::transaction(function () use ($student, $values): void {
            $locked = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $guardian = Guardian::query()->whereKey($values['guardian_id'])->lockForUpdate()->first();
            if (! $guardian) {
                throw ValidationException::withMessages(['guardian_id' => 'Parent introuvable.']);
            }
            if ($values['is_payer'] ?? false) {
                DB::table('guardian_student')->where('student_id', $locked->id)->where('is_payer', true)->update(['is_payer' => false, 'updated_at' => now()]);
            }
            $locked->guardians()->syncWithoutDetaching([$guardian->id => [
                'relationship' => $values['relationship'], 'is_payer' => (bool) ($values['is_payer'] ?? false),
            ]]);
        }, 3);

        return $students->show($request, $student);
    }
}
