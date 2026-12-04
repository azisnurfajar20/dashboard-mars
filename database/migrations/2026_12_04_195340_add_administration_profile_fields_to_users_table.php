<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 80)->nullable()->unique('uq_users_username');
            $table->string('phone', 32)->nullable();
            $table->string('job_title', 100)->nullable();
            $table->string('division', 100)->nullable();
            $table->string('team', 100)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('account_status', 16)->default('active')->index('ix_users_account_status');
            $table->date('joined_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('ix_users_account_status');
            $table->dropUnique('uq_users_username');
            $table->dropColumn([
                'username', 'phone', 'job_title', 'division', 'team', 'region', 'account_status',
                'joined_at', 'last_login_at',
            ]);
        });
    }
};
