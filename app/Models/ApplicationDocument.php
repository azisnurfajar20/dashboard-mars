<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationDocument extends Model
{
    protected $fillable = ['kind', 'private_path', 'status', 'verified_by', 'verified_at', 'notes'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }
}
