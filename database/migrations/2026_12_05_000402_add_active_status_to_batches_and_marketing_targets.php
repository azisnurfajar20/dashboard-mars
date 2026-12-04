<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_batches', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });
        Schema::table('marketing_targets', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('marketing_targets', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });
        Schema::table('admission_batches', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });
    }
};
