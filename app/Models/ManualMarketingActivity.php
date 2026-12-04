<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManualMarketingActivity extends Model
{
    public const CATEGORIES = [
        'whatsapp_followup' => 'Follow-up WhatsApp',
        'phone_call' => 'Phone Call',
        'personal_meeting' => 'Personal Meeting',
        'whatsapp_broadcast' => 'WhatsApp Broadcasting',
        'group_engagement' => 'Group Engagement',
        'content_distribution' => 'Content Distribution',
        'school_outreach' => 'Sosialisasi Sekolah',
        'school_visit' => 'Kunjungan Sekolah',
        'marketing_meeting' => 'Marketing Meeting',
        'online_meeting' => 'Online Meeting',
        'registration_assistance' => 'Registration Assistance',
        'interview_assistance' => 'Interview Assistance',
        'other' => 'Aktivitas Marketing Lainnya',
    ];

    public const STATUSES = [
        'planned' => 'Direncanakan', 'in_progress' => 'Berlangsung', 'completed' => 'Selesai',
        'postponed' => 'Ditunda', 'cancelled' => 'Dibatalkan',
    ];

    protected $fillable = [
        'created_by', 'assigned_user_id', 'school_id', 'category', 'title', 'occurred_at', 'description',
        'target_audience', 'participant_count', 'status', 'result', 'notes',
        'documentation_path', 'documentation_name', 'archived_at',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'archived_at' => 'immutable_datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
