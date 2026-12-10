<?php

namespace App\Http\Requests;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class StatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authentication and the explicit statistics role check run before validation.
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['sometimes', 'required', 'integer', 'min:1', Rule::exists('academic_years', 'id')],
            'class_id' => ['sometimes', 'required', 'integer', 'min:1', Rule::exists('classes', 'id')],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'from' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'granularity' => ['sometimes', 'required', Rule::in(['day', 'week', 'month'])],
        ];
    }

    /** @return array{academic_year_id: int, class_id: ?int, page: int, per_page: int, from: ?string, to: ?string, granularity: string} */
    public function filters(): array
    {
        $values = $this->validated();
        $yearId = isset($values['academic_year_id'])
            ? (int) $values['academic_year_id']
            : AcademicYear::query()->where('is_current', true)->value('id');

        if ($yearId === null) {
            throw ValidationException::withMessages(['academic_year_id' => 'Aucune année scolaire courante.']);
        }

        $classId = isset($values['class_id']) ? (int) $values['class_id'] : null;
        if ($classId !== null && ! SchoolClass::query()->whereKey($classId)->where('academic_year_id', $yearId)->exists()) {
            throw ValidationException::withMessages(['class_id' => 'La classe ne correspond pas à l’année scolaire.']);
        }

        return [
            'academic_year_id' => (int) $yearId,
            'class_id' => $classId,
            'page' => (int) ($values['page'] ?? 1),
            'per_page' => (int) ($values['per_page'] ?? 20),
            'from' => $values['from'] ?? null,
            'to' => $values['to'] ?? null,
            'granularity' => $values['granularity'] ?? 'week',
        ];
    }
}
