<?php

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use Spatie\Permission\Models\Role;

function checkerSale(Tenant $tenant): Sale
{
    $sale = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-20260101-0007-AB', 'status' => 'pending', 'source' => 'customer', 'payment_method' => 'counter', 'grand_total' => 10000, 'customer_name' => 'Rani']);
    SaleItem::create(['sale_id' => $sale->id, 'product_name' => 'Soto Ayam Spesial', 'quantity' => 2, 'unit_price' => 5000, 'subtotal' => 10000, 'total' => 10000]);

    return $sale;
}

it('prints the checker page for a kitchen member and hides it from other tenants', function () {
    $tenant = Tenant::factory()->create(['slug' => 'warung-cek']);
    $other = Tenant::factory()->create(['slug' => 'warung-lain']);
    Role::firstOrCreate(['name' => 'owner']);
    $user = User::factory()->create();
    $user->assignRole('owner');
    $user->tenants()->attach($tenant->id, ['status' => 'active']);
    $sale = checkerSale($tenant);

    $this->actingAs($user)->get(route('checker.show', [$tenant, $sale]).'?size=58')
        ->assertOk()
        ->assertSee('CHECKER DAPUR')
        ->assertSee('class="line big">#7 Bawa pulang', false)
        ->assertSee('class="line tall">2 x Soto Ayam Spesial', false)
        ->assertDontSee('[[')
        ->assertSee('onload="window.print()"', false);

    $this->actingAs($user)->get(route('checker.show', [$tenant, $sale]).'?size=58&preview=1')->assertOk()->assertDontSee('window.print()', false);
    $this->actingAs($user)->get(route('checker.show', [$other, $sale]))->assertNotFound();
});

it('serves the checker page from the token kitchen display without login', function () {
    $tenant = Tenant::factory()->create(['slug' => 'warung-token']);
    TenantSetting::create(['tenant_id' => $tenant->id, 'kitchen_display_token' => 'tok-cek']);
    $sale = checkerSale($tenant);

    $this->get(route('kitchen.display.checker', [$tenant, 'tok-cek', $sale]))->assertOk()->assertSee('Soto Ayam Spesial');
    $this->get(route('kitchen.display.checker', [$tenant, 'tok-salah', $sale]))->assertNotFound();
    $this->get(route('checker.show', [$tenant, $sale]))->assertRedirect();
});
