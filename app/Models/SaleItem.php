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

    public function getModifiersTotalAttribute(): float
    {
        return (float) $this->modifiers->sum('price');
    }
}
