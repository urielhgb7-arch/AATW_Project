<?php

namespace App\Http\Requests;

use App\Rules\ValidPercentage;
use App\Support\Percentage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class InstallmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['bail', 'required', 'integer:strict', 'min:1', 'exists:academic_years,id'],
            'level' => ['required', 'string', 'max:255'],
            'installments' => ['bail', 'required', 'array', 'list', 'between:1,10000'],
            'installments.*' => ['required', 'array'],
            'installments.*.rank' => ['required', 'integer:strict', 'between:1,2147483647', 'distinct'],
            'installments.*.percentage' => ['required', new ValidPercentage],
            'installments.*.due_date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $items = $this->input('installments');
            if (! is_array($items) || $items === []) {
                return;
            }

            $total = 0;
            foreach ($items as $item) {
                try {
                    $total += Percentage::basisPoints(is_array($item) ? ($item['percentage'] ?? null) : null);
                } catch (InvalidArgumentException) {
                    return; // The per-item validation already reports the error.
                }
            }

            if ($total !== 10000) {
                $validator->errors()->add('installments', 'La somme des pourcentages doit etre exactement 100 %.');
            }
        }];
    }
}
