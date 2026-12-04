<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MarsSettings
{
    public const DEFAULTS = [
        'general.organization_name' => 'MARS',
        'marketing.registration_url' => '',
        'marketing.group_url' => '',
        'marketing.default_follow_up_interval_days' => 1,
        'marketing.default_lead_priority' => 'cold',
        'marketing.default_lead_source_id' => null,
        'admission.default_period_id' => null,
    ];

    public function get(string $key): mixed
    {
        $stored = DB::table('settings')->where('key', $key)->value('value');
        if (! is_string($stored)) {
            return self::DEFAULTS[$key] ?? null;
        }
        $decoded = json_decode($stored, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : self::DEFAULTS[$key] ?? null;
    }

    public function values(): array
    {
        $values = self::DEFAULTS;
        $stored = DB::table('settings')->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key');
        foreach ($stored as $key => $json) {
            $values[$key] = json_decode($json, true) ?? self::DEFAULTS[$key];
        }

        return $values;
    }
}
