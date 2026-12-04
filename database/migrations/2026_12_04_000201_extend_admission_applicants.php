<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table): void {
            $table->string('registration_number', 30)->nullable()->unique();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('birth_place', 120)->nullable();
            $table->date('birth_date')->nullable();
            $table->text('address')->nullable();
            $table->string('guardian_name', 160)->nullable();
            $table->string('guardian_relation', 80)->nullable();
            $table->string('guardian_whatsapp', 24)->nullable();
            $table->string('guardian_occupation', 120)->nullable();
            $table->string('desired_batch', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
        });

        DB::table('applications')->select('id')->whereNull('registration_number')->chunkById(250, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('applications')->where('id', $row->id)->update(['registration_number' => sprintf('APP-%08d', $row->id)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table): void {
            $table->dropUnique(['registration_number']);
            $table->dropConstrainedForeignId('assigned_user_id');
            $table->dropColumn([
                'registration_number', 'birth_place', 'birth_date', 'address', 'guardian_name', 'guardian_relation',
                'guardian_whatsapp', 'guardian_occupation', 'desired_batch', 'notes', 'archived_at',
            ]);
        });
    }
};
