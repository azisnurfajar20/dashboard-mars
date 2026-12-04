<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionPaymentInstallment extends Model
{
    protected $table = 'payment_installments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_on' => 'immutable_date'];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AdmissionPayment::class, 'payment_installment_id');
    }
}
