<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdmissionRegistration extends Model
{
    protected $table = 'registrations';

    protected $fillable = ['application_id', 'registration_number', 'student_number', 'admission_batch_id',
        'status', 'registered_at', 'deadline', 'checklist', 'notes'];

    protected function casts(): array
    {
        return ['checklist' => 'array', 'registered_at' => 'immutable_datetime', 'deadline' => 'immutable_date'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(AdmissionBatch::class, 'admission_batch_id');
    }
}
