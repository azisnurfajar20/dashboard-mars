<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingEvent extends Model
{
    protected $fillable = [
        'title', 'kind', 'starts_at', 'ends_at', 'location', 'notes', 'status', 'meeting_url',
        'target_audience', 'reminder_minutes', 'recurrence', 'recurs_until', 'assigned_user_id',
    ];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }
}
