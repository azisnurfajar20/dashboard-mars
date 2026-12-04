<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->string('data_scope', 16)->default('own')->after('name');
        });

        DB::table('roles')->whereIn('code', ['super_admin', 'marketing_manager', 'admission_staff'])
            ->update(['data_scope' => 'all']);
        DB::table('roles')->where('code', 'marketing_staff')->update(['data_scope' => 'own']);
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('data_scope');
        });
    }
};
