<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class OpenFeesRequest extends OverdueSearchRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['granularity']);
        $rules['status'] = ['sometimes', 'required', Rule::in(['pending', 'partial', 'overdue'])];

        return $rules;
    }

    public function filters(): array
    {
        return [...parent::filters(), 'status' => $this->validated('status')];
    }
}
