<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeeScheduleRequest extends FormRequest
{
    use NormalizesJsonIntegerFields;

    protected function prepareForValidation(): void
    {
        $this->normalizeJsonIntegerFields(['academic_year_id', 'fee_type_id', 'amount']);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $year = $this->input('academic_year_id');
        $level = $this->input('level');
        $feeTypeRules = ['bail', 'required', 'integer:strict', 'min:1', 'exists:fee_types,id'];

        // Do not pass malformed arrays or objects as SQL bindings before their own validation fails.
        if (is_int($year) && $year > 0 && is_string($level)) {
            $feeTypeRules[] = Rule::unique('fee_schedules', 'fee_type_id')
                ->where('academic_year_id', $year)
                ->where('level', $level)
                ->ignore($this->route('feeSchedule')?->id);
        }

        return [
            'academic_year_id' => ['bail', 'required', 'integer:strict', 'min:1', 'exists:academic_years,id'],
            'level' => ['required', 'string', 'max:255'],
            'fee_type_id' => $feeTypeRules,
            'amount' => ['required', 'integer:strict', 'between:0,2147483647'],
        ];
    }
}
