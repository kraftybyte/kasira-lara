<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'product_id',
        'product_name',
        'sku',
        'quantity',
        'unit_price',
        'discount',
        'tax',
        'subtotal',
        'total',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * Identitas baris untuk checker dapur: produk, varian (urut), catatan.
     */
    public function kitchenKey(): string
    {
        return $this->product_id.'|'.$this->modifiers->pluck('product_modifier_id')->sort()->implode(',').'|'.trim((string) $this->notes);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(SaleItemModifier::class);
    }

    /**
     * Bahan baku dari modifier baris ini untuk seluruh qty baris: [ingredient_id => jumlah].
     * Modifier yang sudah dihapus dari menu tidak dihitung (product_modifier_id-nya null).
     *
     * @return array<int, float>
     */
    public function modifierIngredientUsage(): array
    {
        $ids = $this->modifiers->pluck('product_modifier_id')->filter()->all();
        $usage = [];

        foreach ($ids === [] ? [] : ProductModifier::query()->whereIn('id', $ids)->whereNotNull('ingredient_id')->get() as $modifier) {
            if ((float) $modifier->ingredient_quantity > 0) {
                $id = (int) $modifier->ingredient_id;
                $usage[$id] = ($usage[$id] ?? 0.0) + (float) $modifier->ingredient_quantity * (float) $this->quantity;
            }
        }

        return $usage;
    }

    public function getModifiersTotalAttribute(): float
    {
        return (float) $this->modifiers->sum('price');
    }
}
