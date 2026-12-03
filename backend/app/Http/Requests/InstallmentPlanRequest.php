<?php

namespace App\Http\Requests;

use App\Services\Fees\InstallmentInput;
use App\Support\ExactJsonInteger;
use App\Support\ExactJsonNumber;
use App\Support\JsonNumberTokens;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use JsonException;

class InstallmentPlanRequest extends FormRequest
{
    use NormalizesJsonIntegerFields;

    /** @var array<string, string> */
    private array $inputErrors = [];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->isJson()) {
            return;
        }
        try {
            $exact = JsonNumberTokens::decode($this->getContent());
        } catch (JsonException) {
            $this->inputErrors['body'] = 'Le corps JSON est invalide.';

            return;
        }
        if (! ($exact instanceof \stdClass)) {
            $this->inputErrors['body'] = 'Le corps JSON doit etre un objet.';

            return;
        }
        $this->normalizeJsonIntegerFields(['academic_year_id'], $exact);
        // Laravel's associative JSON decoding turns an object with keys "0", "1", ...
        // into a PHP list. The API contract requires a JSON array, not such an object.
        if (property_exists($exact, 'installments') && ! is_array($exact->installments)) {
            $this->inputErrors['installments'] = 'Les tranches doivent former un tableau JSON.';

            return;
        }
        $items = $this->input('installments');
        if (! is_array($items)) {
            return;
        }
        foreach ($items as $index => &$item) {
            $exactItem = $exact->installments[$index] ?? null;
            if (! ($exactItem instanceof \stdClass)) {
                $this->inputErrors["installments.$index"] = 'La tranche doit etre un objet JSON.';

                continue;
            }
            if (! is_array($item)) {
                continue;
            }
            if (($exactItem->rank ?? null) instanceof ExactJsonNumber) {
                $item['rank'] = ExactJsonInteger::normalize($exactItem->rank);
            }
            if (! array_key_exists('percentage', $item)) {
                continue;
            }
            if (is_int($item['percentage']) || is_float($item['percentage'])) {
                $token = $exactItem->percentage ?? null;
                if (! $token instanceof ExactJsonNumber) {
                    $this->inputErrors["installments.$index.percentage"] = 'Lecture exacte du nombre impossible.';
                } else {
                    $item['percentage'] = $token;
                }
            }
        }
        unset($item);
        $this->merge(['installments' => $items]);
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['bail', 'required', 'integer:strict', 'min:1', 'exists:academic_years,id'],
            'level' => ['required', 'string', 'max:255'],
            'installments' => ['bail', 'required', 'array', 'list', 'between:1,10000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->inputErrors as $field => $message) {
                $validator->errors()->add($field, $message);
            }
            $items = $this->input('installments');
            if (! is_array($items) || ! array_is_list($items) || count($items) < 1 || count($items) > 10000) {
                return;
            }
            try {
                app(InstallmentInput::class)->normalize($items);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        }];
    }
}
