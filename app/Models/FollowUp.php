<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUp extends Model
{
    public const CHANNELS = [
        'whatsapp_personal' => 'WhatsApp personal',
        'whatsapp_group' => 'Grup WhatsApp',
        'phone' => 'Telepon',
        'meeting' => 'Pertemuan langsung',
        'information' => 'Berbagi informasi',
        'registration_reminder' => 'Pengingat pendaftaran',
    ];

    public const PRIORITIES = ['urgent' => 'Mendesak', 'high' => 'Tinggi', 'normal' => 'Normal', 'low' => 'Rendah'];

    public const RESULTS = [
        'responded' => 'Merespons',
        'no_response' => 'Tidak merespons',
        'interested' => 'Tertarik',
        'need_more_information' => 'Perlu informasi tambahan',
        'considering' => 'Mempertimbangkan',
        'ready_to_register' => 'Siap mendaftar',
        'not_interested' => 'Tidak tertarik',
    ];

    protected $fillable = ['lead_id', 'assigned_user_id', 'channel', 'priority', 'status', 'due_at', 'notes', 'completed_at', 'result'];

    protected $attributes = ['status' => 'scheduled', 'priority' => 'normal'];

    protected function casts(): array
    {
        return ['due_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
