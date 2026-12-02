<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads', indexName: 'fk_applications_lead_id')->restrictOnDelete();
            $table->foreignId('admission_period_id')->constrained('admission_periods', indexName: 'fk_applications_admission_period_id')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('programs', indexName: 'fk_applications_program_id')->restrictOnDelete();
            $table->string('status', 32)->default('submitted');
            $table->dateTime('submitted_at');
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', indexName: 'fk_applications_verified_by')->nullOnDelete();
            $table->dateTime('acceptance_confirmed_at')->nullable();
            $table->dateTime('guardian_confirmed_at')->nullable();
            $table->unique(['lead_id', 'admission_period_id', 'program_id'], 'uq_applications_lead_id_admission_period_id_program_id');
            $table->index(['admission_period_id', 'status'], 'ix_applications_admission_period_id_status');
            $table->timestamps();
        });

        Schema::create('application_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications', indexName: 'fk_application_documents_application_id')->restrictOnDelete();
            $table->string('kind', 50);
            $table->string('private_path', 512);
            $table->string('status', 24)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users', indexName: 'fk_application_documents_verified_by')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->index(['application_id', 'kind'], 'ix_application_documents_application_id_kind');
            $table->timestamps();
        });

        Schema::create('interviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications', indexName: 'fk_interviews_application_id')->restrictOnDelete();
            $table->foreignId('interviewer_id')->nullable()->constrained('users', indexName: 'fk_interviews_interviewer_id')->nullOnDelete();
            $table->string('mode', 16)->nullable();
            $table->string('status', 32)->default('unscheduled');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('location_or_link', 512)->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->text('notes')->nullable();
            $table->index(['interviewer_id', 'starts_at'], 'ix_interviews_interviewer_id_starts_at');
            $table->index(['application_id', 'status'], 'ix_interviews_application_id_status');
            $table->timestamps();
        });

        Schema::create('selection_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications', indexName: 'fk_selection_results_application_id')->restrictOnDelete();
            $table->foreignId('decided_by')->constrained('users', indexName: 'fk_selection_results_decided_by')->restrictOnDelete();
            $table->string('outcome', 24);
            $table->text('notes')->nullable();
            $table->dateTime('decided_at');
            $table->index(['application_id', 'decided_at'], 'ix_selection_results_application_id_decided_at');
            $table->timestamps();
        });

        Schema::create('registrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications', indexName: 'fk_registrations_application_id')->restrictOnDelete();
            $table->unique('application_id', 'uq_registrations_application_id');
            $table->string('status', 32)->default('pending');
            $table->dateTime('registered_at')->nullable();
            $table->dateTime('enrolled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_period_id')->constrained('admission_periods', indexName: 'fk_payment_plans_admission_period_id')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('programs', indexName: 'fk_payment_plans_program_id')->restrictOnDelete();
            $table->foreignId('registration_id')->nullable()->constrained('registrations', indexName: 'fk_payment_plans_registration_id')->nullOnDelete();
            $table->unique('registration_id', 'uq_payment_plans_registration_id');
            $table->string('name', 120);
            $table->decimal('tuition_fee', 15, 2);
            $table->decimal('registration_fee', 15, 2);
            $table->decimal('discount_amount', 15, 2);
            $table->unsignedSmallInteger('installment_count');
            $table->date('payment_deadline')->nullable();
            $table->index(['admission_period_id', 'program_id'], 'ix_payment_plans_admission_period_id_program_id');
            $table->timestamps();
        });

        Schema::create('payment_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_plan_id')->constrained('payment_plans', indexName: 'fk_payment_installments_payment_plan_id')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->decimal('amount', 15, 2);
            $table->date('due_on');
            $table->unique(['payment_plan_id', 'sequence'], 'uq_payment_installments_payment_plan_id_sequence');
            $table->index(['due_on'], 'ix_payment_installments_due_on');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_installment_id')->constrained('payment_installments', indexName: 'fk_payments_payment_installment_id')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->dateTime('received_at');
            $table->string('proof_private_path', 512)->nullable();
            $table->string('status', 24)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users', indexName: 'fk_payments_verified_by')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->index(['payment_installment_id', 'status'], 'ix_payments_payment_installment_id_status');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_installments');
        Schema::dropIfExists('payment_plans');
        Schema::dropIfExists('registrations');
        Schema::dropIfExists('selection_results');
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('application_documents');
        Schema::dropIfExists('applications');
    }
};
