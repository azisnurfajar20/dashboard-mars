<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique('uq_content_categories_code');
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('content_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_category_id')->constrained('content_categories', indexName: 'fk_content_plans_content_category_id')->restrictOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns', indexName: 'fk_content_plans_campaign_id')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users', indexName: 'fk_content_plans_assigned_user_id')->nullOnDelete();
            $table->string('title', 160);
            $table->string('target_audience', 160)->nullable();
            $table->text('caption')->nullable();
            $table->string('media_path', 512)->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->string('target_group', 160)->nullable();
            $table->string('status', 24)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->text('notes')->nullable();
            $table->index(['status', 'scheduled_at'], 'ix_content_plans_status_scheduled_at');
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique('uq_message_templates_code');
            $table->string('title', 160);
            $table->string('category', 60);
            $table->text('body');
            $table->json('allowed_variables')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('marketing_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_period_id')->nullable()->constrained('admission_periods', indexName: 'fk_marketing_events_admission_period_id')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads', indexName: 'fk_marketing_events_lead_id')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users', indexName: 'fk_marketing_events_assigned_user_id')->nullOnDelete();
            $table->string('kind', 40);
            $table->string('title', 160);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('location', 255)->nullable();
            $table->text('notes')->nullable();
            $table->index(['kind', 'starts_at'], 'ix_marketing_events_kind_starts_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_events');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('content_plans');
        Schema::dropIfExists('content_categories');
    }
};
