<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_plans', function (Blueprint $table): void {
            $table->string('invoice_number', 40)->nullable()->unique();
            $table->decimal('additional_fee', 15, 2)->default(0);
            $table->decimal('early_bird_discount', 15, 2)->default(0);
            $table->decimal('scholarship_amount', 15, 2)->default(0);
            $table->dateTime('cancelled_at')->nullable();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('reference_number', 100)->nullable()->unique();
            $table->string('method', 24)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropUnique(['reference_number']);
            $table->dropColumn(['reference_number', 'method', 'notes']);
        });

        Schema::table('payment_plans', function (Blueprint $table): void {
            $table->dropUnique(['invoice_number']);
            $table->dropColumn(['invoice_number', 'additional_fee', 'early_bird_discount', 'scholarship_amount', 'cancelled_at']);
        });
    }
};
