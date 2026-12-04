<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table): void {
            $table->uuid('group_key')->nullable()->index();
            $table->json('assessment')->nullable();
            $table->decimal('score', 5, 2)->nullable();
            $table->string('recommendation', 40)->nullable();
            $table->dateTime('completed_at')->nullable();
        });

        Schema::table('selection_results', function (Blueprint $table): void {
            $table->string('workflow_state', 16)->nullable();
            $table->text('conditions')->nullable();
            $table->dateTime('conditions_verified_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->string('announcement_number', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('selection_results', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['workflow_state', 'conditions', 'conditions_verified_at', 'approved_at', 'published_at', 'announcement_number']);
        });
        Schema::table('interviews', function (Blueprint $table): void {
            $table->dropIndex(['group_key']);
            $table->dropColumn(['group_key', 'assessment', 'score', 'recommendation', 'completed_at']);
        });
    }
};
