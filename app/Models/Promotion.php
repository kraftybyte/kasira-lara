<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Promo: voucher (punya kode), promo otomatis (tanpa kode), happy hour (jadwal), khusus member.
 * applies_to 'order' = potongan per transaksi, 'items' = potongan per baris produk (bisa dibatasi kategori/produk).
 */
class Promotion extends Model
{
    protected $fillable = [
        'tenant_id', 'name', 'code', 'type', 'value', 'applies_to', 'category_id', 'product_id',
        'min_subtotal', 'max_discount', 'member_only', 'days', 'start_time', 'end_time',
        'starts_at', 'ends_at', 'usage_limit', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'member_only' => 'boolean',
            'days' => 'array',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'usage_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Promotion $promotion): void {
            if (blank($promotion->tenant_id)) {
                $promotion->tenant_id = Filament::getTenant()?->id;
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function isVoucher(): bool
    {
        return filled($this->code);
    }

    /**
     * Pemakaian dihitung dari sale yang memakai promo ini (bukan counter), jadi pembatalan otomatis mengembalikan kuota.
     * Sale pending (QRIS/VA menunggu bayar) ikut dihitung agar kuota terpesan sampai dibatalkan.
     */
    public function usedCount(?int $excludeSaleId = null): int
    {
        return $this->sales()
            ->where('status', '!=', 'cancelled')
            ->when($excludeSaleId, fn ($q) => $q->whereKeyNot($excludeSaleId))
            ->count();
    }

    /**
     * Alasan promo tidak bisa dipakai sekarang, atau null kalau bisa. Jadwal dinilai pada waktu tenant.
     */
    public function unavailableReason(CarbonInterface $now, bool $customerIsMember, ?int $excludeSaleId = null): ?string
    {
        if (! $this->is_active) {
            return 'Promo tidak aktif';
        }

        if ($this->starts_at && $now->toDateString() < $this->starts_at->toDateString()) {
            return 'Promo belum mulai';
        }

        if ($this->ends_at && $now->toDateString() > $this->ends_at->toDateString()) {
            return 'Promo sudah berakhir';
        }

        if (is_array($this->days) && $this->days !== [] && ! in_array($now->dayOfWeekIso, array_map('intval', $this->days), true)) {
            return 'Promo tidak berlaku hari ini';
        }

        if ($this->start_time && $this->end_time) {
            $time = $now->format('H:i:s');
            $start = substr((string) $this->start_time, 0, 8);
            $end = substr((string) $this->end_time, 0, 8);
            // Jendela lewat tengah malam (22:00-02:00) dibolehkan
            $inside = $start <= $end ? ($time >= $start && $time <= $end) : ($time >= $start || $time <= $end);

            if (! $inside) {
                return 'Promo di luar jam berlaku';
            }
        }

        if ($this->usage_limit !== null && $this->usedCount($excludeSaleId) >= $this->usage_limit) {
            return 'Kuota promo sudah habis';
        }

        if ($this->member_only && ! $customerIsMember) {
            return 'Promo khusus member';
        }

        return null;
    }

    /**
     * Potongan untuk nominal tertentu: persen dibatasi max_discount, nominal tetap tidak melebihi dasar.
     */
    /**
     * Potongan untuk nominal ini; potongan tetap pada promo produk dihitung per unit ($units = jumlah di baris).
     */
    public function discountOn(float $amount, float $units = 1.0): float
    {
        if ($amount <= 0) {
            return 0.0;
        }

        $discount = $this->type === 'percent'
            ? $amount * ((float) $this->value / 100)
            : (float) $this->value * max(1.0, $units);

        if ($this->type === 'percent' && $this->max_discount !== null && (float) $this->max_discount > 0) {
            $discount = min($discount, (float) $this->max_discount);
        }

        return round(max(0.0, min($discount, $amount)), 2);
    }

    /**
     * Promo baris produk ini berlaku untuk produk tersebut?
     */
    public function coversProduct(int $productId, ?int $categoryId): bool
    {
        if ($this->product_id !== null) {
            return (int) $this->product_id === $productId;
        }

        if ($this->category_id !== null) {
            return $categoryId !== null && (int) $this->category_id === $categoryId;
        }

        return true;
    }
}
