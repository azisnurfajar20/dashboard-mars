<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique('uq_roles_code');
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique('uq_permissions_code');
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('role_id')->constrained('roles', indexName: 'fk_role_user_role_id')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', indexName: 'fk_role_user_user_id')->cascadeOnDelete();
            $table->unique(['role_id', 'user_id'], 'uq_role_user_role_id_user_id');
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('permission_id')->constrained('permissions', indexName: 'fk_permission_role_permission_id')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles', indexName: 'fk_permission_role_role_id')->cascadeOnDelete();
            $table->unique(['permission_id', 'role_id'], 'uq_permission_role_permission_id_role_id');
            $table->timestamps();
        });

        Schema::create('admission_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique('uq_admission_periods_code');
            $table->string('name', 120);
            $table->unsignedSmallInteger('year');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_active')->default(false);
            $table->index(['year', 'is_active'], 'ix_admission_periods_year_is_active');
            $table->timestamps();
        });

        Schema::create('programs', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique('uq_programs_code');
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('schools', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->nullable()->unique('uq_schools_code');
            $table->string('name', 180);
            $table->string('city', 120)->nullable();
            $table->index(['name', 'city'], 'ix_schools_name_city');
            $table->timestamps();
        });

        Schema::create('lead_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique('uq_lead_sources_code');
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_period_id')->constrained('admission_periods', indexName: 'fk_campaigns_admission_period_id')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unique(['admission_period_id', 'code'], 'uq_campaigns_admission_period_id_code');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique('uq_settings_key');
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users', indexName: 'fk_settings_updated_by')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('lead_sources');
        Schema::dropIfExists('schools');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('admission_periods');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
