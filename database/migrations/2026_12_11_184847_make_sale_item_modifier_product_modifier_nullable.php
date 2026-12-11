<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    /**
     * Riwayat struk harus tetap utuh saat topping dihapus dari menu: nama dan harga sudah tersalin di baris ini.
     */
    public function up(): void
    {
        Schema::table('sale_item_modifiers', function (Blueprint $table) {
            $table->dropForeign(['product_modifier_id']);
            $table->unsignedBigInteger('product_modifier_id')->nullable()->change();
            $table->foreign('product_modifier_id')->references('id')->on('product_modifiers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_item_modifiers', function (Blueprint $table) {
            $table->dropForeign(['product_modifier_id']);
            $table->unsignedBigInteger('product_modifier_id')->nullable(false)->change();
            $table->foreign('product_modifier_id')->references('id')->on('product_modifiers')->cascadeOnDelete();
        });
    }
};
