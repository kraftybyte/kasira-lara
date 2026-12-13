<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_modifiers', function (Blueprint $table) {
            // Bahan baku opsional yang ikut berkurang saat modifier terjual; shortcut: satu bahan per modifier, pakai pivot kalau butuh resep
            $table->foreignId('ingredient_id')->nullable()->after('price_adjustment')->constrained()->nullOnDelete();
            $table->decimal('ingredient_quantity', 10, 3)->nullable()->after('ingredient_id');
        });
    }

    public function down(): void
    {
        Schema::table('product_modifiers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ingredient_id');
            $table->dropColumn('ingredient_quantity');
        });
    }
};
