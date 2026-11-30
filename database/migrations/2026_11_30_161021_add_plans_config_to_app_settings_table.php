<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga, batas, dan fitur paket yang diubah lewat menu Paket & Harga; menimpa bawaan config/plans.php.
     */
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->json('plans_config')->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('plans_config');
        });
    }
};
