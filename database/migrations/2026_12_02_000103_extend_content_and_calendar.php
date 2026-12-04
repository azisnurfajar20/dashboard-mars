<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_plans', function (Blueprint $table): void {
            $table->string('distribution_channel', 40)->nullable();
            $table->string('call_to_action', 255)->nullable();
            $table->string('support_url', 512)->nullable();
            $table->string('media_name', 255)->nullable();
        });
        Schema::table('marketing_events', function (Blueprint $table): void {
            $table->string('status', 24)->default('scheduled');
            $table->string('meeting_url', 512)->nullable();
            $table->string('target_audience', 160)->nullable();
            $table->unsignedSmallInteger('reminder_minutes')->nullable();
            $table->string('recurrence', 12)->nullable();
            $table->date('recurs_until')->nullable();
        });
        $categories = config('mars_marketing.content_categories');
        foreach ($categories as $code => $name) {
            DB::table('content_categories')->insertOrIgnore([
                'code' => $code, 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('marketing_events', fn (Blueprint $table) => $table->dropColumn([
            'status', 'meeting_url', 'target_audience', 'reminder_minutes', 'recurrence', 'recurs_until',
        ]));
        Schema::table('content_plans', fn (Blueprint $table) => $table->dropColumn([
            'distribution_channel', 'call_to_action', 'support_url', 'media_name',
        ]));
    }
};
