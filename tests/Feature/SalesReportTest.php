<?php

use App\Filament\Pages\Reports\SalesReport;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemModifier;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('totals every matching sale, not only the first page', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);

    foreach (range(1, 120) as $i) {
        Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => "INV-{$i}", 'status' => 'completed', 'payment_method' => $i % 2 ? 'cash' : 'qris', 'subtotal' => 1000, 'grand_total' => 1000]);
    }

    $page = Livewire::test(SalesReport::class)->assertOk()->instance();

    expect($page->totalSales)->toBe(120)
        ->and($page->totalRevenue)->toBe(120000.0)
        ->and($page->salesByPaymentMethod['cash']['count'])->toBe(60)
        ->and($page->sales->total())->toBe(120)
        ->and($page->sales->count())->toBe(100);
});

it('leaves cancelled and unpaid sales out of the totals unless that status is chosen', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-OK', 'status' => 'completed', 'payment_method' => 'cash', 'subtotal' => 1000, 'grand_total' => 1000]);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-BATAL', 'status' => 'cancelled', 'payment_method' => 'cash', 'subtotal' => 5000, 'grand_total' => 5000]);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-OPEN', 'status' => 'open', 'subtotal' => 7000, 'grand_total' => 7000]);

    $page = Livewire::test(SalesReport::class)->assertOk();

    expect($page->instance()->totalRevenue)->toBe(1000.0)
        ->and($page->instance()->totalSales)->toBe(1);

    expect($page->set('statusFilter', 'cancelled')->instance()->totalRevenue)->toBe(5000.0);
});

it('lists the best-selling modifiers with quantity and revenue', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Umum', 'slug' => 'umum']);
    $kopi = Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'sku' => 'KOP-1', 'name' => 'Kopi', 'selling_price' => 20000, 'stock' => 10, 'is_active' => true]);
    $sale = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-MOD', 'status' => 'completed', 'payment_method' => 'cash', 'subtotal' => 46000, 'grand_total' => 46000]);
    $item = SaleItem::create(['sale_id' => $sale->id, 'product_id' => $kopi->id, 'product_name' => 'Kopi', 'quantity' => 2, 'unit_price' => 20000, 'subtotal' => 46000, 'total' => 46000]);
    SaleItemModifier::create(['sale_item_id' => $item->id, 'modifier_name' => 'Extra susu', 'price' => 3000]);
    SaleItemModifier::create(['sale_item_id' => $item->id, 'modifier_name' => 'Dingin', 'price' => 0]);

    $top = Livewire::test(SalesReport::class)->assertOk()->instance()->topModifiers;

    expect($top->pluck('modifier_name')->all())->toBe(['Extra susu', 'Dingin'])
        ->and((float) $top[0]->total_qty)->toBe(2.0)
        ->and((float) $top[0]->total_sales)->toBe(6000.0);
});
