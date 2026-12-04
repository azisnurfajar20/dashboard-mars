<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    public const STATUSES = [
        'submitted' => 'New Applicant', 'under_verification' => 'Under Verification', 'incomplete_documents' => 'Incomplete Documents',
        'verified' => 'Verified', 'interview_scheduled' => 'Interview Scheduled', 'selection_process' => 'Selection Process',
        'accepted' => 'Accepted', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn', 'registered' => 'Registered',
    ];

    protected $fillable = [
        'lead_id', 'program_id', 'admission_period_id', 'assigned_user_id', 'birth_place', 'birth_date', 'address',
        'guardian_name', 'guardian_relation', 'guardian_whatsapp', 'guardian_occupation', 'desired_batch', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime', 'verified_at' => 'datetime', 'birth_date' => 'date', 'archived_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriod::class, 'admission_period_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    public function documentRequirements(): array
    {
        return config('admission-applicants.required_by_program')[$this->program?->code]
            ?? config('admission-applicants.default_required');
    }
}
