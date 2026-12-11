<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Menghitung diskon keranjang: promo per baris (produk/kategori, happy hour), promo per transaksi,
 * voucher berkode, diskon member (tier_discount pelanggan), dan diskon manual kasir.
 * Per baris dipakai satu promo terbaik; per transaksi dipakai voucher kalau ada, kalau tidak promo otomatis/member terbaik.
 */
class PromotionEngine
{
    protected CarbonInterface $now;

    /** @var Collection<int, Promotion> */
    protected Collection $available;

    public function __construct(protected Tenant $tenant, protected ?Customer $customer = null, ?CarbonInterface $now = null)
    {
        $this->now = $now ?? $tenant->now();
        $isMember = (bool) ($customer?->is_member ?? false);
        $this->available = Promotion::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Promotion $p) => $p->unavailableReason($this->now, $isMember) === null)
            ->values();
    }

    /**
     * @param  array<int|string, array{product_id: int|string, quantity: int|float, total: float|int}>  $lines  baris keranjang, kunci = kunci keranjang
     * @return array{
     *   lines: array<int|string, array{discount: float, promotion_id: ?int, promotion_name: ?string}>,
     *   gross: float, item_discount: float, after_items: float,
     *   order: array{amount: float, promotion_id: ?int, label: ?string, is_voucher: bool},
     *   manual: float, order_discount: float, discount: float, net: float,
     *   promotion_id: ?int, voucher_code: ?string, voucher_error: ?string
     * }
     */
    public function apply(array $lines, ?string $voucherCode = null, float $manualDiscount = 0.0, bool $manualIsPercent = false): array
    {
        $voucherCode = trim((string) $voucherCode);
        $voucher = null;
        $voucherError = null;

        if ($voucherCode !== '') {
            [$voucher, $voucherError] = $this->resolveVoucher($voucherCode);
        }

        $categoryByProduct = Product::query()
            ->whereIn('id', collect($lines)->pluck('product_id')->map(fn ($id) => (int) $id)->unique())
            ->pluck('category_id', 'id');

        $itemPromos = $this->available->filter(fn (Promotion $p) => $p->applies_to === 'items' && ! $p->isVoucher());
        if ($voucher?->applies_to === 'items') {
            $itemPromos = $itemPromos->push($voucher);
        }

        $resultLines = [];
        $gross = 0.0;
        $itemDiscount = 0.0;
        $voucherCoveredLine = false;

        foreach ($lines as $key => $line) {
            $total = (float) ($line['total'] ?? 0);
            $productId = (int) ($line['product_id'] ?? 0);
            $categoryId = $categoryByProduct[$productId] ?? null;
            $gross += $total;

            $best = null;
            $bestAmount = 0.0;
            foreach ($itemPromos as $promo) {
                if (! $promo->coversProduct($productId, $categoryId !== null ? (int) $categoryId : null)) {
                    continue;
                }
                $amount = $promo->discountOn($total, (float) ($line['quantity'] ?? 1));
                if ($amount > $bestAmount) {
                    $best = $promo;
                    $bestAmount = $amount;
                }
                if ($voucher && $promo->is($voucher)) {
                    $voucherCoveredLine = true;
                }
            }

            $itemDiscount += $bestAmount;
            $resultLines[$key] = ['discount' => $bestAmount, 'promotion_id' => $best?->id, 'promotion_name' => $best?->name];
        }

        if ($voucher?->applies_to === 'items' && ! $voucherCoveredLine) {
            $voucherError = 'Voucher tidak berlaku untuk produk di keranjang';
            $voucher = null;
        }

        $afterItems = round($gross - $itemDiscount, 2);

        // Potongan per transaksi: voucher mengalahkan promo otomatis dan diskon member; tidak ditumpuk
        $order = ['amount' => 0.0, 'promotion_id' => null, 'label' => null, 'is_voucher' => false];

        if ($voucher?->applies_to === 'order') {
            if ($afterItems < (float) $voucher->min_subtotal) {
                $voucherError = 'Minimal belanja Rp '.number_format((float) $voucher->min_subtotal, 0, ',', '.');
                $voucher = null;
            } else {
                $order = ['amount' => $voucher->discountOn($afterItems), 'promotion_id' => $voucher->id, 'label' => $voucher->name, 'is_voucher' => true];
            }
        }

        if ($order['amount'] <= 0 && $afterItems > 0) {
            foreach ($this->available as $promo) {
                if ($promo->applies_to !== 'order' || $promo->isVoucher() || $afterItems < (float) $promo->min_subtotal) {
                    continue;
                }
                $amount = $promo->discountOn($afterItems);
                if ($amount > $order['amount']) {
                    $order = ['amount' => $amount, 'promotion_id' => $promo->id, 'label' => $promo->name, 'is_voucher' => false];
                }
            }

            $tier = (float) ($this->customer?->tier_discount ?? 0);
            if (($this->customer?->is_member ?? false) && $tier > 0) {
                $amount = round($afterItems * $tier / 100, 2);
                if ($amount > $order['amount']) {
                    $order = ['amount' => $amount, 'promotion_id' => null, 'label' => 'Diskon member '.rtrim(rtrim(number_format($tier, 2, '.', ''), '0'), '.').'%', 'is_voucher' => false];
                }
            }
        }

        $manual = $manualIsPercent
            ? round($afterItems * min(100.0, max(0.0, $manualDiscount)) / 100, 2)
            : round(max(0.0, $manualDiscount), 2);
        $orderDiscount = round(min($afterItems, $order['amount'] + $manual), 2);
        $net = round($afterItems - $orderDiscount, 2);

        return [
            'lines' => $resultLines,
            'gross' => round($gross, 2),
            'item_discount' => round($itemDiscount, 2),
            'after_items' => $afterItems,
            'order' => $order,
            'manual' => $manual,
            'order_discount' => $orderDiscount,
            'discount' => round($itemDiscount + $orderDiscount, 2),
            'net' => $net,
            'promotion_id' => $voucher?->id ?? $order['promotion_id'],
            'voucher_code' => $voucher?->code,
            'voucher_error' => $voucherError,
        ];
    }

    /**
     * Promo per transaksi yang berlaku otomatis sekarang (tanpa kode), untuk spanduk di menu QR.
     *
     * @return Collection<int, Promotion>
     */
    public function activeOrderPromos(): Collection
    {
        return $this->available->filter(fn (Promotion $p) => $p->applies_to === 'order' && ! $p->isVoucher())->values();
    }

    /**
     * Promo per produk yang berlaku otomatis sekarang (happy hour, promo kategori), untuk layar sambutan.
     *
     * @return Collection<int, Promotion>
     */
    public function activeItemPromos(): Collection
    {
        return $this->available->filter(fn (Promotion $p) => $p->applies_to === 'items' && ! $p->isVoucher())->values();
    }

    /**
     * Dipanggil di dalam transaksi pembayaran: kunci tiap promo yang dipakai hasil apply() dan cek ulang
     * ketersediaannya (kuota, jadwal) supaya dua kasir tidak melewati kuota bersamaan.
     *
     * @param  array{lines: array<int|string, array{promotion_id: ?int}>, order: array{promotion_id: ?int}, promotion_id: ?int}  $pricing
     *
     * @throws RuntimeException alasan promo tidak lagi bisa dipakai
     */
    public function claim(array $pricing, ?int $excludeSaleId = null): void
    {
        $ids = collect($pricing['lines'])->pluck('promotion_id')->push($pricing['order']['promotion_id'], $pricing['promotion_id'] ?? null)->filter()->unique();

        foreach ($ids as $id) {
            $promotion = Promotion::query()->where('tenant_id', $this->tenant->id)->whereKey($id)->lockForUpdate()->first();
            $reason = $promotion
                ? $promotion->unavailableReason($this->now, (bool) ($this->customer?->is_member ?? false), $excludeSaleId)
                : 'Promo tidak ditemukan';

            if ($reason !== null) {
                throw new RuntimeException($reason);
            }
        }
    }

    /**
     * @return array{0: ?Promotion, 1: ?string}
     */
    protected function resolveVoucher(string $code): array
    {
        $promo = Promotion::query()
            ->where('tenant_id', $this->tenant->id)
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])
            ->first();

        if (! $promo) {
            return [null, 'Kode voucher tidak ditemukan'];
        }

        $reason = $promo->unavailableReason($this->now, (bool) ($this->customer?->is_member ?? false));

        return $reason ? [null, $reason] : [$promo, null];
    }
}
