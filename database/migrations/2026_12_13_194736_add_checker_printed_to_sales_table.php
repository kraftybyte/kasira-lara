<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // Jumlah per baris (produk|varian|catatan) yang sudah masuk checker dapur; checker berikutnya hanya memuat selisihnya
            $table->json('checker_printed')->nullable()->after('kitchen_completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('checker_printed');
        });
    }
};
