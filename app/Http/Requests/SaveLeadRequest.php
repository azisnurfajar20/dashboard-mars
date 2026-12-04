<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Policies\MarsAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveLeadRequest extends FormRequest
{
    public function authorize(MarsAccess $access): bool
    {
        if (Gate::denies('mars.leads')) {
            return false;
        }

        if ($this->route('lead') !== null) {
            $access->leads($this->user())->findOrFail($this->route('lead'));
        }

        return true;
    }

    public function rules(): array
    {
        return self::leadRules();
    }

    public static function leadRules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:160'],
            'admission_period_id' => ['bail', 'required', 'integer', Rule::exists('admission_periods', 'id')],
            'program_id' => ['bail', 'nullable', 'integer', Rule::exists('programs', 'id')],
            'school_id' => ['bail', 'nullable', 'integer', Rule::exists('schools', 'id')],
            'lead_source_id' => ['bail', 'nullable', 'integer', Rule::exists('lead_sources', 'id')],
            'whatsapp' => ['nullable', 'string', 'max:24', 'regex:/^\+?[0-9][0-9 ().-]*$/D'],
            'email' => ['nullable', 'string', 'max:254', 'email'],
            'domicile' => ['nullable', 'string', 'max:120'],
            'school_major' => ['nullable', 'string', 'max:120'],
            'graduation_year' => ['nullable', 'integer', 'between:1900,2200'],
            'province' => ['nullable', 'string', 'max:120'],
            'marketing_notes' => ['nullable', 'string', 'max:5000'],
            'priority' => ['sometimes', 'required', Rule::in(Lead::PRIORITIES)],
            'do_not_contact' => ['sometimes', 'boolean'],
        ];
    }
}
