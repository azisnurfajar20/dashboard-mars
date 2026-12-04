<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->constrained()->restrictOnDelete();
            $table->foreignId('admission_period_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'admission_period_id', 'name'], 'uq_admission_batch');
        });
        Schema::table('registrations', function (Blueprint $table): void {
            $table->string('registration_number', 48)->nullable()->unique();
            $table->string('student_number', 48)->nullable()->unique();
            $table->foreignId('admission_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('deadline')->nullable();
            $table->json('checklist')->nullable();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('admission_batch_id');
            $table->dropUnique(['registration_number']);
            $table->dropUnique(['student_number']);
            $table->dropColumn(['registration_number', 'student_number', 'deadline', 'checklist', 'notes']);
        });
        Schema::dropIfExists('admission_batches');
    }
};
