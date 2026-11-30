<?php

use App\Filament\Pages\POS;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * @return array{0: Tenant, 1: User}
 */
function displayWorld(): array
{
    Role::firstOrCreate(['name' => 'owner']);
    $tenant = Tenant::factory()->create(['slug' => 'warung-layar', 'timezone' => 'Asia/Jakarta']);
    TenantSetting::create(['tenant_id' => $tenant->id, 'store_name' => 'Warung Layar', 'customer_display_token' => 'tok-layar-1']);
    $user = User::factory()->create();
    $user->assignRole('owner');
    $user->tenants()->attach($tenant->id, ['status' => 'active']);

    return [$tenant, $user];
}

it('refuses a wrong token and welcomes customers while the cart is empty', function () {
    [, $user] = displayWorld();

    $this->get("/customer-display/warung-layar/salah/{$user->id}")->assertNotFound();
    $this->get("/customer-display/warung-layar/tok-layar-1/{$user->id}")->assertOk()->assertSee('Selamat datang')->assertSee('Warung Layar');
});

it('shows the cashier cart, the QR, and the thank-you screen from the published snapshot', function () {
    [$tenant, $user] = displayWorld();
    $key = "customer-display:{$tenant->id}:{$user->id}";
    $base = ['items' => [['name' => 'Nasi Goreng', 'quantity' => 2, 'unit_price' => 20000, 'total' => 36000, 'promo' => 'Promo makan', 'modifiers' => ['Pedas']]], 'gross' => 40000, 'discount' => 4000, 'discount_label' => null, 'tax' => 0, 'fee' => 0, 'total' => 36000, 'qr' => null, 'paid' => [], 'at' => time()];

    Cache::put($key, ['status' => 'cart'] + $base);
    $this->get("/customer-display/warung-layar/tok-layar-1/{$user->id}")->assertSee('Nasi Goreng')->assertSee('Pedas')->assertSee('Promo makan')->assertSee('Rp 36.000');

    Cache::put($key, ['status' => 'qris', 'qr' => 'https://example.test/qr.png'] + $base);
    $this->get("/customer-display/warung-layar/tok-layar-1/{$user->id}")->assertSee('Scan untuk bayar')->assertSee('https://example.test/qr.png');

    Cache::put($key, ['status' => 'paid', 'items' => [], 'paid' => ['invoice' => 'INV-1', 'total' => 36000, 'paid' => 50000, 'change' => 14000, 'method' => 'cash', 'at' => time()]] + $base);
    $this->get("/customer-display/warung-layar/tok-layar-1/{$user->id}")->assertSee('Terima kasih')->assertSee('Rp 14.000');

    Cache::put($key, ['status' => 'paid', 'items' => [], 'paid' => ['invoice' => 'INV-1', 'total' => 36000, 'paid' => 50000, 'change' => 14000, 'method' => 'cash', 'at' => time() - 60]] + $base);
    $this->get("/customer-display/warung-layar/tok-layar-1/{$user->id}")->assertSee('Selamat datang')->assertDontSee('Terima kasih');
});

it('publishes the cart from the POS on every request and links the display from the header', function () {
    [$tenant, $user] = displayWorld();
    test()->actingAs($user);
    Filament::setTenant($tenant);
    $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Makanan', 'slug' => 'makanan']);
    $nasi = Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'sku' => 'NG', 'name' => 'Nasi Goreng', 'selling_price' => 20000, 'stock' => 10, 'is_active' => true]);

    Livewire::test(POS::class)
        ->assertSee("/customer-display/warung-layar/tok-layar-1/{$user->id}")
        ->call('addToCart', $nasi);

    $snapshot = Cache::get("customer-display:{$tenant->id}:{$user->id}");
    expect($snapshot['status'])->toBe('cart')
        ->and($snapshot['items'][0]['name'])->toBe('Nasi Goreng')
        ->and($snapshot['total'])->toBe(20000.0);
});
