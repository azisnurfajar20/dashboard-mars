<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_marketing_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->string('category', 48);
            $table->string('title', 180);
            $table->dateTime('occurred_at');
            $table->text('description')->nullable();
            $table->string('target_audience', 160)->nullable();
            $table->unsignedInteger('participant_count')->nullable();
            $table->string('status', 24)->default('planned');
            $table->string('result', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('documentation_path', 512)->nullable();
            $table->string('documentation_name', 255)->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->index(['occurred_at', 'status'], 'ix_manual_marketing_activities_time_status');
            $table->index(['assigned_user_id', 'occurred_at'], 'ix_manual_marketing_activities_assignee_time');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_marketing_activities');
    }
};
