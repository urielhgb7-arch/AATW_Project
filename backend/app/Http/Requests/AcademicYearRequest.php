<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AcademicYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $calendarDate = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                $fail('La date doit etre valide au format AAAA-MM-JJ.');
            }
        };

        return [
            'label' => ['bail', 'required', 'string', 'max:255', Rule::unique('academic_years', 'label')->ignore($this->route('academicYear')?->id)],
            'start_date' => ['bail', 'required', 'date_format:Y-m-d', $calendarDate],
            'end_date' => ['bail', 'required', 'date_format:Y-m-d', $calendarDate, 'after:start_date'],
            'is_current' => ['sometimes', 'boolean:strict'],
        ];
    }
}
