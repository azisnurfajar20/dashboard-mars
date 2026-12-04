<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SelectionDecision extends Model
{
    public const OUTCOMES = [
        'pending' => 'Pending', 'accepted' => 'Accepted', 'conditionally_accepted' => 'Conditionally Accepted',
        'rejected' => 'Rejected', 'waitlisted' => 'Waitlisted',
    ];

    protected $table = 'selection_results';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'decided_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime', 'conditions_verified_at' => 'immutable_datetime',
        ];
    }
}
