<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmissionInterview extends Model
{
    public const MODES = ['offline' => 'Offline', 'online' => 'Online', 'phone' => 'Phone Interview'];

    public const STATUSES = [
        'unscheduled' => 'Belum dijadwalkan', 'scheduled' => 'Terjadwal', 'rescheduled' => 'Dijadwalkan ulang',
        'in_progress' => 'Berlangsung', 'completed' => 'Selesai', 'no_show' => 'Tidak hadir', 'cancelled' => 'Dibatalkan',
    ];

    public const RECOMMENDATIONS = [
        'recommended' => 'Recommended', 'with_conditions' => 'Recommended with Conditions',
        'further_assessment' => 'Further Assessment Required', 'not_recommended' => 'Not Recommended',
    ];

    protected $table = 'interviews';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime', 'assessment' => 'array', 'score' => 'decimal:2',
        ];
    }
}
