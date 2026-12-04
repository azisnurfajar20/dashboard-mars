<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionPaymentPlan extends Model
{
    protected $table = 'payment_plans';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tuition_fee' => 'decimal:2', 'registration_fee' => 'decimal:2', 'additional_fee' => 'decimal:2',
            'discount_amount' => 'decimal:2', 'early_bird_discount' => 'decimal:2', 'scholarship_amount' => 'decimal:2',
            'payment_deadline' => 'immutable_date', 'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function installments(): HasMany
    {
        return $this->hasMany(AdmissionPaymentInstallment::class, 'payment_plan_id');
    }

    public function invoiceLabel(): string
    {
        return $this->invoice_number ?? 'INV-'.$this->id;
    }
}
