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
        $rules = self::leadRules();
        $lead = $this->route('lead') instanceof Lead
            ? $this->route('lead')
            : ($this->route('lead') ? Lead::query()->find($this->route('lead')) : null);
        if ($lead instanceof Lead) {
            foreach (['admission_period_id' => 'admission_period_id', 'program_id' => 'program_id', 'school_id' => 'school_id', 'lead_source_id' => 'lead_source_id'] as $field => $column) {
                if ((string) $this->input($field) === (string) $lead->{$column}) {
                    $table = ['admission_period_id' => 'admission_periods', 'program_id' => 'programs', 'school_id' => 'schools', 'lead_source_id' => 'lead_sources'][$field];
                    $rules[$field] = ['bail', $field === 'admission_period_id' ? 'required' : 'nullable', 'integer', Rule::exists($table, 'id')];
                }
            }
        }

        return $rules;
    }

    public static function leadRules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:160'],
            'admission_period_id' => ['bail', 'required', 'integer', Rule::exists('admission_periods', 'id')->where('is_active', true)],
            'program_id' => ['bail', 'nullable', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
            'school_id' => ['bail', 'nullable', 'integer', Rule::exists('schools', 'id')->where('is_active', true)],
            'lead_source_id' => ['bail', 'nullable', 'integer', Rule::exists('lead_sources', 'id')->where('is_active', true)],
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
