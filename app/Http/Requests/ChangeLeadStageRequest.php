<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeLeadStageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'stage' => ['required', 'string', Rule::in(array_keys(config('lead-pipeline.stages')))],
            'reason' => ['nullable', 'string', 'max:1000'],
            'registration_confirmed' => ['nullable', 'boolean'],
        ];
    }
}
