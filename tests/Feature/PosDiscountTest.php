<?php

use App\Filament\Pages\POS;
use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\ReceiptText;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * @return array{0: Tenant, 1: Product, 2: Product}
 */
function discountWorld(string $role = 'owner'): array
{
    Role::firstOrCreate(['name' => $role]);
    $tenant = Tenant::factory()->create(['timezone' => 'Asia/Jakarta']);
    TenantSetting::create(['tenant_id' => $tenant->id, 'show_tax' => true, 'tax_rate' => 11]);
    $user = User::factory()->create();
    $user->assignRole($role);
    $user->tenants()->attach($tenant->id, ['status' => 'active']);
    test()->actingAs($user);
    Filament::setTenant($tenant);

    $makanan = Category::create(['tenant_id' => $tenant->id, 'name' => 'Makanan', 'slug' => 'makanan']);
    $minuman = Category::create(['tenant_id' => $tenant->id, 'name' => 'Minuman', 'slug' => 'minuman']);
    $nasi = Product::create(['tenant_id' => $tenant->id, 'category_id' => $makanan->id, 'sku' => 'NG', 'name' => 'Nasi Goreng', 'selling_price' => 100000, 'stock' => 10, 'is_active' => true]);
    $teh = Product::create(['tenant_id' => $tenant->id, 'category_id' => $minuman->id, 'sku' => 'ET', 'name' => 'Es Teh', 'selling_price' => 11000, 'stock' => 10, 'is_active' => true]);

    return [$tenant, $nasi, $teh];
}

afterEach(fn () => Carbon::setTestNow());

it('takes a manual percent discount off tax-inclusive prices and backs the tax out of the net', function () {
    [, $nasi, $teh] = discountWorld();

    Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->call('addToCart', $teh)
        ->set('manualDiscount', 10)
        ->set('manualDiscountType', 'percent')
        ->set('paidAmount', 100000)
        ->call('processPayment')
        ->assertSet('cart', [])
        ->assertSet('manualDiscount', 0);

    expect(Sale::first())
        ->subtotal->toBe('111000.00')
        ->discount->toBe('11100.00')
        ->tax->toBe('9900.00')
        ->grand_total->toBe('99900.00')
        ->change_amount->toBe('100.00');
});

it('applies a voucher at the POS, records it on the sale and the receipt, and rejects a bad code', function () {
    [$tenant, $nasi] = discountWorld();
    $voucher = Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Hemat 20rb', 'code' => 'HEMAT20', 'type' => 'fixed', 'value' => 20000, 'applies_to' => 'order', 'min_subtotal' => 50000]);

    $pos = Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->set('voucherCode', 'salah')
        ->call('applyVoucher')
        ->assertSet('appliedVoucher', null)
        ->assertSet('voucherMessage', 'Kode voucher tidak ditemukan')
        ->set('voucherCode', 'hemat20')
        ->call('applyVoucher')
        ->assertSet('appliedVoucher', 'HEMAT20')
        ->assertSet('voucherMessage', null)
        ->call('openCheckout')
        ->assertSee('Voucher HEMAT20');

    expect($pos->instance()->subtotal)->toBe(80000.0);

    $pos->set('paidAmount', 80000)->call('processPayment')->assertSet('appliedVoucher', null);

    $sale = Sale::first();
    expect($sale)
        ->discount->toBe('20000.00')
        ->promotion_id->toBe($voucher->id)
        ->voucher_code->toBe('HEMAT20')
        ->grand_total->toBe('80000.00')
        ->and($voucher->usedCount())->toBe(1)
        ->and(implode("\n", ReceiptText::lines($sale, 48)))->toContain('Diskon HEMAT20')->toContain('-Rp 20.000');
});

it('gives the happy-hour line discount inside the window and shows it on the cart', function () {
    [$tenant, $nasi, $teh] = discountWorld();
    $promo = Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Happy hour minuman', 'type' => 'percent', 'value' => 50, 'applies_to' => 'items', 'category_id' => $teh->category_id, 'start_time' => '15:00', 'end_time' => '17:00']);
    Carbon::setTestNow(Carbon::parse('2026-12-02 16:00', 'Asia/Jakarta'));

    Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->call('addToCart', $teh)
        ->assertSee('Happy hour minuman')
        ->set('paidAmount', 110000)
        ->call('processPayment');

    $sale = Sale::first();
    $tehLine = $sale->items()->where('product_id', $teh->id)->first();
    expect($sale)->discount->toBe('5500.00')->grand_total->toBe('105500.00')->promotion_id->toBeNull()
        ->and($tehLine)->discount->toBe('5500.00')->total->toBe('5500.00')
        ->and($sale->items()->where('product_id', $nasi->id)->value('discount'))->toBe('0.00');

    Carbon::setTestNow(Carbon::parse('2026-12-02 18:00', 'Asia/Jakarta'));
    expect(Livewire::test(POS::class)->call('addToCart', $teh)->instance()->subtotal)->toBe(11000.0)
        ->and($promo->usedCount())->toBe(0); // promo per produk tanpa kode tidak dihitung kuotanya
});

it('applies the member tier discount only when a member is selected', function () {
    [$tenant, $nasi] = discountWorld();
    $member = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Ani', 'is_member' => true, 'tier_discount' => 15]);
    $guest = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Budi', 'is_member' => false, 'tier_discount' => 15]);

    $pos = Livewire::test(POS::class)->call('addToCart', $nasi);
    expect($pos->instance()->subtotal)->toBe(100000.0);

    $pos->set('customerId', $guest->id);
    expect($pos->instance()->subtotal)->toBe(100000.0);

    $pos->set('customerId', $member->id)->assertSee('Diskon member 15%');
    expect($pos->instance()->subtotal)->toBe(85000.0);

    $pos->set('paidAmount', 85000)->call('processPayment');
    expect(Sale::first())->discount->toBe('15000.00')->grand_total->toBe('85000.00')->customer_id->toBe($member->id);
});

it('refuses payment when the voucher quota ran out after it was applied', function () {
    [$tenant, $nasi] = discountWorld();
    $voucher = Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Sekali', 'code' => 'SEKALI', 'type' => 'fixed', 'value' => 5000, 'applies_to' => 'order', 'usage_limit' => 1]);

    $pos = Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->set('voucherCode', 'SEKALI')
        ->call('applyVoucher')
        ->assertSet('appliedVoucher', 'SEKALI');

    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-LAIN', 'status' => 'completed', 'promotion_id' => $voucher->id, 'grand_total' => 1]);

    $pos->set('paidAmount', 100000)->call('processPayment')->assertNotified('Voucher tidak bisa dipakai');

    expect(Sale::count())->toBe(1)->and($pos->get('cart'))->toHaveCount(1);
});

it('lets the owner create a promo for the active tenant and keeps kitchen staff out', function () {
    [$tenant] = discountWorld();

    Livewire::test(CreatePromotion::class)
        ->fillForm(['name' => 'Voucher baru', 'code' => ' promo10 ', 'type' => 'percent', 'value' => 10, 'applies_to' => 'order', 'days' => [1, 2]])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Promotion::first())->tenant_id->toBe($tenant->id)->code->toBe('PROMO10')->days->toBe([1, 2])
        ->and(PromotionResource::canViewAny())->toBeTrue();

    Role::firstOrCreate(['name' => 'kitchen']);
    $kitchen = User::factory()->create();
    $kitchen->assignRole('kitchen');
    $kitchen->tenants()->attach($tenant->id, ['status' => 'active']);
    test()->actingAs($kitchen);

    expect(PromotionResource::canViewAny())->toBeFalse();
});

it('lets a fully discounted sale be paid at Rp 0', function () {
    [$tenant, $nasi] = discountWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Gratis', 'code' => 'GRATIS', 'type' => 'percent', 'value' => 100, 'applies_to' => 'order']);

    Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->set('voucherCode', 'GRATIS')
        ->call('applyVoucher')
        ->assertSet('appliedVoucher', 'GRATIS')
        ->set('paidAmount', 0)
        ->call('processPayment')
        ->assertSet('cart', []);

    expect(Sale::first())->status->toBe('completed')->grand_total->toBe('0.00')
        ->and($nasi->fresh()->stock)->toBe(9.0);
});

it('multiplies a fixed per-product discount by the quantity on the line', function () {
    [$tenant, $nasi] = discountWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Nasi hemat', 'type' => 'fixed', 'value' => 5000, 'applies_to' => 'items', 'product_id' => $nasi->id]);

    Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->call('addToCart', $nasi)
        ->call('addToCart', $nasi)
        ->set('paidAmount', 300000)
        ->call('processPayment');

    expect(Sale::first())->discount->toBe('15000.00')->grand_total->toBe('285000.00');
});

it('applies an item voucher only to its product and rejects it on a cart without that product', function () {
    [$tenant, $nasi, $teh] = discountWorld();
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Teh 10%', 'code' => 'TEH10', 'type' => 'percent', 'value' => 10, 'applies_to' => 'items', 'product_id' => $teh->id]);

    Livewire::test(POS::class)
        ->call('addToCart', $nasi)
        ->set('voucherCode', 'TEH10')
        ->call('applyVoucher')
        ->assertSet('appliedVoucher', null)
        ->assertSet('voucherMessage', 'Voucher tidak berlaku untuk produk di keranjang')
        ->call('addToCart', $teh)
        ->set('voucherCode', 'TEH10')
        ->call('applyVoucher')
        ->assertSet('appliedVoucher', 'TEH10')
        ->set('paidAmount', 200000)
        ->call('processPayment');

    expect(Sale::first())->discount->toBe('1100.00')
        ->and(SaleItem::where('product_id', $teh->id)->value('discount'))->toBe('1100.00')
        ->and(SaleItem::where('product_id', $nasi->id)->value('discount'))->toBe('0.00');
});
