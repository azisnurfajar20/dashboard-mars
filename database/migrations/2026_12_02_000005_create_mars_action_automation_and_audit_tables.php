<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique('uq_automation_rules_code');
            $table->string('name', 150);
            $table->boolean('is_enabled')->default(false);
            $table->json('configuration');
            $table->timestamps();
        });

        Schema::create('automation_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_rule_id')->constrained('automation_rules', indexName: 'fk_automation_logs_automation_rule_id')->restrictOnDelete();
            $table->string('execution_key', 160)->unique('uq_automation_logs_execution_key');
            $table->string('status', 24);
            $table->dateTime('executed_at');
            $table->json('context')->nullable();
            $table->text('error_message')->nullable();
            $table->index(['automation_rule_id', 'executed_at'], 'ix_automation_logs_automation_rule_id_executed_at');
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained('leads', indexName: 'fk_tasks_lead_id')->nullOnDelete();
            $table->foreignId('follow_up_id')->nullable()->constrained('follow_ups', indexName: 'fk_tasks_follow_up_id')->nullOnDelete();
            $table->foreignId('interview_id')->nullable()->constrained('interviews', indexName: 'fk_tasks_interview_id')->nullOnDelete();
            $table->foreignId('content_plan_id')->nullable()->constrained('content_plans', indexName: 'fk_tasks_content_plan_id')->nullOnDelete();
            $table->foreignId('payment_installment_id')->nullable()->constrained('payment_installments', indexName: 'fk_tasks_payment_installment_id')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users', indexName: 'fk_tasks_assigned_user_id')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users', indexName: 'fk_tasks_completed_by')->nullOnDelete();
            $table->string('title', 180);
            $table->string('category', 48);
            $table->string('priority', 16)->default('normal');
            $table->string('status', 24)->default('open');
            $table->string('dedupe_key', 160)->nullable()->unique('uq_tasks_dedupe_key');
            $table->dateTime('due_at');
            $table->dateTime('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->index(['assigned_user_id', 'status', 'due_at'], 'ix_tasks_assigned_user_id_status_due_at');
            $table->index(['status', 'due_at'], 'ix_tasks_status_due_at');
            $table->timestamps();
        });

        Schema::create('task_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks', indexName: 'fk_task_activities_task_id')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users', indexName: 'fk_task_activities_actor_id')->nullOnDelete();
            $table->string('action', 40);
            $table->dateTime('occurred_at');
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->index(['task_id', 'occurred_at'], 'ix_task_activities_task_id_occurred_at');
            $table->timestamps();
        });

        Schema::create('marketing_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_period_id')->constrained('admission_periods', indexName: 'fk_marketing_targets_admission_period_id')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('programs', indexName: 'fk_marketing_targets_program_id')->restrictOnDelete();
            $table->string('metric', 40);
            $table->date('window_starts_on');
            $table->date('window_ends_on');
            $table->unsignedInteger('target_value');
            $table->unique(['admission_period_id', 'program_id', 'metric', 'window_starts_on', 'window_ends_on'], 'uq_marketing_targets_joined_window');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->morphs('notifiable');
            $table->string('type', 180);
            $table->text('data');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users', indexName: 'fk_audit_logs_actor_id')->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 100);
            $table->string('subject_id', 64);
            $table->string('request_id', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('occurred_at');
            $table->index(['subject_type', 'subject_id', 'occurred_at'], 'ix_audit_logs_subject_type_subject_id_occurred_at');
            $table->index(['actor_id', 'occurred_at'], 'ix_audit_logs_actor_id_occurred_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('marketing_targets');
        Schema::dropIfExists('task_activities');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('automation_logs');
        Schema::dropIfExists('automation_rules');
    }
};
