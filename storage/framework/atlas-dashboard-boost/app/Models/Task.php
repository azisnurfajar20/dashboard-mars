<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    public const CONTACT_CATEGORIES = ['follow_up', 'contact'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function isContactWork(): bool
    {
        return $this->follow_up_id !== null || in_array($this->category, self::CONTACT_CATEGORIES, true);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
