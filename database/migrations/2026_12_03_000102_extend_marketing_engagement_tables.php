<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', function (Blueprint $table): void {
            $table->string('priority', 16)->default('normal');
            $table->string('result', 32)->nullable();
        });

        Schema::create('message_template_favorites', function (Blueprint $table): void {
            $table->foreignId('message_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['message_template_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_template_favorites');
        Schema::table('follow_ups', function (Blueprint $table): void {
            $table->dropColumn(['priority', 'result']);
        });
    }
};
