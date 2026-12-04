<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentPlan extends Model
{
    protected $fillable = [
        'content_category_id', 'title', 'caption', 'target_audience', 'distribution_channel', 'scheduled_at',
        'assigned_user_id', 'call_to_action', 'support_url', 'status', 'notes', 'published_at', 'media_path', 'media_name',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ContentCategory::class, 'content_category_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
