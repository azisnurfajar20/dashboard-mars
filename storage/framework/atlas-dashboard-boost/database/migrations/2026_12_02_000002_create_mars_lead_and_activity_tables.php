<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_period_id')->constrained('admission_periods', indexName: 'fk_leads_admission_period_id')->restrictOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs', indexName: 'fk_leads_program_id')->nullOnDelete();
            $table->foreignId('school_id')->nullable()->constrained('schools', indexName: 'fk_leads_school_id')->nullOnDelete();
            $table->foreignId('lead_source_id')->nullable()->constrained('lead_sources', indexName: 'fk_leads_lead_source_id')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns', indexName: 'fk_leads_campaign_id')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users', indexName: 'fk_leads_assigned_user_id')->nullOnDelete();
            $table->string('full_name', 160);
            $table->string('whatsapp', 24)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('gender', 24)->nullable();
            $table->string('domicile', 120)->nullable();
            $table->unsignedSmallInteger('graduation_year')->nullable();
            $table->string('status', 40)->default('new_lead');
            $table->string('priority', 16)->default('cold');
            $table->text('concerns')->nullable();
            $table->text('marketing_notes')->nullable();
            $table->dateTime('last_contact_at')->nullable();
            $table->string('next_action', 160)->nullable();
            $table->dateTime('next_follow_up_at')->nullable();
            $table->dateTime('do_not_contact_at')->nullable();
            $table->softDeletes();
            $table->index(['admission_period_id', 'status'], 'ix_leads_admission_period_id_status');
            $table->index(['assigned_user_id', 'next_follow_up_at'], 'ix_leads_assigned_user_id_next_follow_up_at');
            $table->index(['admission_period_id', 'whatsapp'], 'ix_leads_admission_period_id_whatsapp');
            $table->index(['admission_period_id', 'email'], 'ix_leads_admission_period_id_email');
            $table->timestamps();
        });

        Schema::create('lead_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads', indexName: 'fk_lead_activities_lead_id')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users', indexName: 'fk_lead_activities_actor_id')->nullOnDelete();
            $table->string('type', 40);
            $table->string('channel', 32)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('occurred_at');
            $table->index(['lead_id', 'occurred_at'], 'ix_lead_activities_lead_id_occurred_at');
            $table->timestamps();
        });

        Schema::create('lead_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads', indexName: 'fk_lead_status_histories_lead_id')->restrictOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users', indexName: 'fk_lead_status_histories_changed_by')->nullOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('reason')->nullable();
            $table->dateTime('changed_at');
            $table->index(['lead_id', 'changed_at'], 'ix_lead_status_histories_lead_id_changed_at');
            $table->timestamps();
        });

        Schema::create('follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads', indexName: 'fk_follow_ups_lead_id')->restrictOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users', indexName: 'fk_follow_ups_assigned_user_id')->nullOnDelete();
            $table->string('dedupe_key', 160)->nullable()->unique('uq_follow_ups_dedupe_key');
            $table->string('status', 32)->default('scheduled');
            $table->string('channel', 32)->nullable();
            $table->dateTime('due_at');
            $table->dateTime('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->index(['status', 'due_at'], 'ix_follow_ups_status_due_at');
            $table->index(['lead_id', 'due_at'], 'ix_follow_ups_lead_id_due_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('lead_status_histories');
        Schema::dropIfExists('lead_activities');
        Schema::dropIfExists('leads');
    }
};
