<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Isi QRIS (paymentNumber dari Paywuz) sekitar 300 karakter, lebih panjang dari VARCHAR(255).
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->text('paywuz_qr_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('paywuz_qr_url', 255)->nullable()->change();
        });
    }
};
