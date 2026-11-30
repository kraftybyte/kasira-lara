<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('plan', 20)->default('gratis')->after('is_active');
            $table->timestamp('plan_expires_at')->nullable()->after('plan');
            $table->boolean('plan_trial')->default(false)->after('plan_expires_at');
        });

        // Tenant yang sudah beroperasi tidak boleh tiba-tiba terkunci: beri paket tertinggi tanpa batas waktu
        DB::table('tenants')->update(['plan' => 'bisnis']);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['plan', 'plan_expires_at', 'plan_trial']);
        });
    }
};
