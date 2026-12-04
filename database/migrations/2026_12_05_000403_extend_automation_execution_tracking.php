<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automation_rules', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(1);
        });
        Schema::table('automation_logs', function (Blueprint $table): void {
            $table->unsignedInteger('rule_version')->default(1);
            $table->unsignedTinyInteger('retry_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('automation_logs', function (Blueprint $table): void {
            $table->dropColumn(['rule_version', 'retry_count']);
        });
        Schema::table('automation_rules', function (Blueprint $table): void {
            $table->dropColumn('version');
        });
    }
};
