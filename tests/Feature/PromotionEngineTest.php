<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\Tenant;
use App\Services\PromotionEngine;
use Carbon\Carbon;

/**
 * @return array{0: Tenant, 1: Product, 2: Product}
 */
function promoWorld(): array
{
    $tenant = Tenant::factory()->create(['timezone' => 'Asia/Jakarta']);
    $makanan = Category::create(['tenant_id' => $tenant->id, 'name' => 'Makanan', 'slug' => 'makanan']);
    $minuman = Category::create(['tenant_id' => $tenant->id, 'name' => 'Minuman', 'slug' => 'minuman']);
    $nasi = Product::create(['tenant_id' => $tenant->id, 'category_id' => $makanan->id, 'sku' => 'NG', 'name' => 'Nasi Goreng', 'selling_price' => 20000, 'stock' => 10, 'is_active' => true]);
    $teh = Product::create(['tenant_id' => $tenant->id, 'category_id' => $minuman->id, 'sku' => 'ET', 'name' => 'Es Teh', 'selling_price' => 5000, 'stock' => 10, 'is_active' => true]);

    return [$tenant, $nasi, $teh];
}

function cartLines(Product $nasi, Product $teh): array
{
    return [
        $nasi->id => ['product_id' => $nasi->id, 'quantity' => 2, 'total' => 40000.0],
        $teh->id => ['product_id' => $teh->id, 'quantity' => 1, 'total' => 5000.0],
    ];
}

it('applies a happy-hour category promo only to covered lines and only inside its window', function () {
    [$tenant, $nasi, $teh] = promoWorld();
    $promo = Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Happy hour minuman', 'type' => 'percent', 'value' => 50, 'applies_to' => 'items', 'category_id' => $teh->category_id, 'days' => [1, 2, 3, 4, 5], 'start_time' => '15:00', 'end_time' => '17:00']);

    $inside = Carbon::parse('2026-12-02 16:00', 'Asia/Jakarta'); // Rabu
    $result = (new PromotionEngine($tenant, null, $inside))->apply(cartLines($nasi, $teh));
    expect($result['lines'][$teh->id]['discount'])->toBe(2500.0)
        ->and($result['lines'][$teh->id]['promotion_id'])->toBe($promo->id)
        ->and($result['lines'][$nasi->id]['discount'])->toBe(0.0)
        ->and($result['item_discount'])->toBe(2500.0)
        ->and($result['net'])->toBe(42500.0);

    $weekend = Carbon::parse('2026-12-05 16:00', 'Asia/Jakarta'); // Sabtu
    expect((new PromotionEngine($tenant, null, $weekend))->apply(cartLines($nasi, $teh))['discount'])->toBe(0.0);

    $late = Carbon::parse('2026-12-02 18:00', 'Asia/Jakarta');
    expect((new PromotionEngine($tenant, null, $late))->apply(cartLines($nasi, $teh))['discount'])->toBe(0.0);
});

it('caps a percent order promo at max_discount and honours min_subtotal', function () {
    [$tenant, $nasi, $teh] = promoWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Diskon 20% maks 5rb', 'type' => 'percent', 'value' => 20, 'applies_to' => 'order', 'max_discount' => 5000, 'min_subtotal' => 30000]);

    $result = (new PromotionEngine($tenant))->apply(cartLines($nasi, $teh));
    expect($result['order']['amount'])->toBe(5000.0)->and($result['net'])->toBe(40000.0);

    $small = (new PromotionEngine($tenant))->apply([$teh->id => ['product_id' => $teh->id, 'quantity' => 1, 'total' => 5000.0]]);
    expect($small['discount'])->toBe(0.0);
});

it('uses a valid voucher instead of auto promos, and explains an invalid one', function () {
    [$tenant, $nasi, $teh] = promoWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Auto 5%', 'type' => 'percent', 'value' => 5, 'applies_to' => 'order']);
    $voucher = Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Voucher 10rb', 'code' => 'HEMAT10', 'type' => 'fixed', 'value' => 10000, 'applies_to' => 'order', 'usage_limit' => 1]);

    $engine = new PromotionEngine($tenant);
    $ok = $engine->apply(cartLines($nasi, $teh), 'hemat10');
    expect($ok['voucher_error'])->toBeNull()
        ->and($ok['order'])->toMatchArray(['amount' => 10000.0, 'promotion_id' => $voucher->id, 'is_voucher' => true])
        ->and($ok['net'])->toBe(35000.0);

    $bad = $engine->apply(cartLines($nasi, $teh), 'NGASAL');
    expect($bad['voucher_error'])->toBe('Kode voucher tidak ditemukan')
        ->and($bad['order']['amount'])->toBe(2250.0); // promo otomatis 5% tetap jalan

    $used = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-V-1', 'status' => 'completed', 'promotion_id' => $voucher->id, 'grand_total' => 35000]);
    expect((new PromotionEngine($tenant))->apply(cartLines($nasi, $teh), 'HEMAT10')['voucher_error'])->toBe('Kuota promo sudah habis');

    expect(fn () => (new PromotionEngine($tenant))->claim($ok))->toThrow(RuntimeException::class, 'Kuota promo sudah habis');
    (new PromotionEngine($tenant))->claim($ok, $used->id); // tagihan yang sama boleh dibayar ulang

    $used->update(['status' => 'cancelled']);
    expect((new PromotionEngine($tenant))->apply(cartLines($nasi, $teh), 'HEMAT10')['voucher_error'])->toBeNull();
});

it('gives member-only promos and the customer tier discount to members only', function () {
    [$tenant, $nasi, $teh] = promoWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Member 15%', 'type' => 'percent', 'value' => 15, 'applies_to' => 'order', 'member_only' => true]);
    $member = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Ani', 'is_member' => true, 'tier_discount' => 20]);
    $guest = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Budi', 'is_member' => false, 'tier_discount' => 20]);

    $forMember = (new PromotionEngine($tenant, $member))->apply(cartLines($nasi, $teh));
    expect($forMember['order']['label'])->toBe('Diskon member 20%')->and($forMember['order']['amount'])->toBe(9000.0);

    expect((new PromotionEngine($tenant, $guest))->apply(cartLines($nasi, $teh))['discount'])->toBe(0.0)
        ->and((new PromotionEngine($tenant))->apply(cartLines($nasi, $teh))['discount'])->toBe(0.0);
});

it('adds the manual cashier discount on top and never goes below zero', function () {
    [$tenant, $nasi, $teh] = promoWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Potongan 10rb', 'type' => 'fixed', 'value' => 10000, 'applies_to' => 'order']);

    $result = (new PromotionEngine($tenant))->apply(cartLines($nasi, $teh), null, 50000);
    expect($result['order_discount'])->toBe(45000.0)->and($result['net'])->toBe(0.0)->and($result['manual'])->toBe(50000.0);
});

it('lets a happy-hour window cross midnight', function () {
    [$tenant, $nasi, $teh] = promoWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Lembur', 'type' => 'fixed', 'value' => 1000, 'applies_to' => 'order', 'start_time' => '22:00', 'end_time' => '02:00']);

    expect((new PromotionEngine($tenant, null, Carbon::parse('2026-12-02 01:00', 'Asia/Jakarta')))->apply(cartLines($nasi, $teh))['discount'])->toBe(1000.0)
        ->and((new PromotionEngine($tenant, null, Carbon::parse('2026-12-02 12:00', 'Asia/Jakarta')))->apply(cartLines($nasi, $teh))['discount'])->toBe(0.0);
});
