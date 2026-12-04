<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmissionBatch extends Model
{
    protected $fillable = ['program_id', 'admission_period_id', 'name', 'capacity'];
}
