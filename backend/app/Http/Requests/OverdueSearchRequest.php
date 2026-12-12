<?php

namespace App\Http\Requests;

class OverdueSearchRequest extends StatsRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'q' => ['sometimes', 'required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/']];
    }

    public function filters(): array
    {
        return [...parent::filters(), 'q' => $this->validated('q')];
    }
}
