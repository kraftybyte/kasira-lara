<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\Table;
use App\Models\Tenant;

test('order page renders when the table has a pending pay-at-counter order', function () {
    $tenant = Tenant::factory()->create();

    $table = Table::create([
        'tenant_id' => $tenant->id,
        'name' => 'Meja 1',
        'slug' => 'meja-1',
        'status' => 'active',
        'is_active' => true,
    ]);

    $sale = Sale::create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'invoice_number' => 'TEST-PENDING',
        'status' => 'pending',
        'source' => 'customer',
        'payment_method' => 'counter',
        'grand_total' => 50000,
    ]);

    $this->get(route('customer.order', ['tenant' => $tenant->slug, 'table' => $table->id]))
        ->assertOk()
        ->assertSee('Menunggu Pembayaran')
        ->assertSee(route('customer.order.payment', ['tenant' => $tenant->slug, 'table' => $table->id, 'sale' => $sale->id]));
});

it('shows promo prices and the order promo banner on the QR menu', function () {
    $tenant = Tenant::factory()->create();
    $table = Table::create(['tenant_id' => $tenant->id, 'name' => 'Meja 1', 'status' => 'available', 'is_active' => true]);
    $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Minuman', 'slug' => 'minuman']);
    Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'sku' => 'ET', 'name' => 'Es Teh', 'selling_price' => 10000, 'stock' => 10, 'is_active' => true]);
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Happy hour minuman', 'type' => 'percent', 'value' => 20, 'applies_to' => 'items', 'category_id' => $category->id]);
    Promotion::create(['tenant_id' => $tenant->id, 'name' => 'Hemat', 'type' => 'fixed', 'value' => 5000, 'applies_to' => 'order', 'min_subtotal' => 30000]);

    $this->get(route('customer.order', ['tenant' => $tenant->slug, 'table' => $table->id]))
        ->assertOk()
        ->assertSee('Happy hour minuman')
        ->assertSee('Rp 8.000')
        ->assertSee('Promo hari ini')
        ->assertSee('Hemat: potongan Rp 5.000, min. belanja Rp 30.000');
});
