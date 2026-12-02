<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    public const PRIORITIES = ['hot', 'warm', 'cold'];

    protected $fillable = [
        'full_name', 'admission_period_id', 'program_id', 'school_id', 'lead_source_id',
        'whatsapp', 'email', 'domicile', 'priority',
    ];

    protected $attributes = ['status' => 'new_lead', 'priority' => 'cold'];

    protected function casts(): array
    {
        return ['do_not_contact_at' => 'datetime'];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriod::class, 'admission_period_id');
    }

    public function admissionPeriod(): BelongsTo
    {
        return $this->period();
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'lead_source_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
