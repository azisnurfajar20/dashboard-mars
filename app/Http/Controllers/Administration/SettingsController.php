<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Services\MarsSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function edit(MarsSettings $settings)
    {
        return view('administration.settings.edit', [
            'settings' => $settings->values(),
            'periods' => DB::table('admission_periods')->where('is_active', true)->orderByDesc('year')->pluck('name', 'id'),
            'sources' => DB::table('lead_sources')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'lastAutomation' => DB::table('automation_logs')->where('status', 'success')->orderByDesc('executed_at')->value('executed_at'),
            'storageWritable' => is_writable(storage_path()),
        ]);
    }

    public function update(Request $request, MarsSettings $settings)
    {
        $data = $request->validate([
            'organization_name' => ['required', 'string', 'max:120'],
            'registration_url' => ['nullable', 'url', 'max:2048'],
            'group_url' => ['nullable', 'url', 'max:2048'],
            'default_follow_up_interval_days' => ['required', 'integer', 'min:1', 'max:90'],
            'default_lead_priority' => ['required', Rule::in(['hot', 'warm', 'cold'])],
            'default_lead_source_id' => ['nullable', 'integer', Rule::exists('lead_sources', 'id')->where('is_active', true)],
            'default_period_id' => ['nullable', 'integer', Rule::exists('admission_periods', 'id')->where('is_active', true)],
        ]);
        $values = [
            'general.organization_name' => trim($data['organization_name']),
            'marketing.registration_url' => $data['registration_url'] ?? '',
            'marketing.group_url' => $data['group_url'] ?? '',
            'marketing.default_follow_up_interval_days' => (int) $data['default_follow_up_interval_days'],
            'marketing.default_lead_priority' => $data['default_lead_priority'],
            'marketing.default_lead_source_id' => isset($data['default_lead_source_id']) ? (int) $data['default_lead_source_id'] : null,
            'admission.default_period_id' => isset($data['default_period_id']) ? (int) $data['default_period_id'] : null,
        ];
        $before = $settings->values();
        $now = now();
        DB::transaction(function () use ($values, $request, $now, $before): void {
            foreach ($values as $key => $value) {
                DB::table('settings')->upsert([[
                    'key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR),
                    'updated_by' => $request->user()->id, 'created_at' => $now, 'updated_at' => $now,
                ]], ['key'], ['value', 'updated_by', 'updated_at']);
            }
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()->id, 'action' => 'settings.updated',
                'subject_type' => 'settings', 'subject_id' => 'messaging',
                'request_id' => substr((string) $request->headers->get('X-Request-ID'), 0, 64) ?: null,
                'metadata' => json_encode(['before' => $before, 'after' => $values], JSON_THROW_ON_ERROR),
                'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });

        return to_route('administration.settings.edit')->with('status', 'Pengaturan tersimpan.');
    }
}
