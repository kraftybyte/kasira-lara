<?php

use App\Filament\Pages\Kitchen;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\KitchenBoard;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('loads the pending and ready lists once per render', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-1', 'status' => 'pending', 'grand_total' => 1000]);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-2', 'status' => 'pending', 'grand_total' => 1000, 'served_at' => now()]);

    DB::enableQueryLog();
    Livewire::test(Kitchen::class)->assertOk();
    $salesQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `sales`'))->count();

    expect($salesQueries)->toBe(2);
});

it('alerts the kitchen only when a new pending order appears between polls', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-1', 'status' => 'pending', 'grand_total' => 1000]);

    $page = Livewire::test(Kitchen::class)
        ->call('poll')
        ->assertNotDispatched('kitchen-new-order');

    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-2', 'status' => 'pending', 'grand_total' => 1000]);

    $page->call('poll')
        ->assertDispatched('kitchen-new-order')
        ->call('poll')
        ->assertNotDispatched('kitchen-new-order');
});

it('shows waiting minutes and escalates the colour after 15 minutes', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-OLD', 'status' => 'pending', 'grand_total' => 1000])
        ->forceFill(['created_at' => now()->subMinutes(20)])->save();
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-NEW', 'status' => 'pending', 'grand_total' => 1000])
        ->forceFill(['created_at' => now()->subMinutes(2)])->save();

    Livewire::test(Kitchen::class)
        ->assertSee('20 mnt')
        ->assertSee('2 mnt')
        ->assertSee('bg-red-600 p-3')
        ->assertDontSee('bg-amber-500 p-3')
        ->assertSee('Aktifkan suara');
});

it('moves an order between columns in place without reloading the page', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    $sale = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-MOVE', 'status' => 'pending', 'grand_total' => 1000]);

    Livewire::test(Kitchen::class)
        ->call('markAsServed', $sale->id)
        ->assertNoRedirect()
        ->assertSee('INV-MOVE')
        ->assertSee('siap')
        ->call('markAsCompleted', $sale->id)
        ->assertNoRedirect()
        ->assertDontSee('INV-MOVE');

    expect($sale->fresh()->kitchen_completed_at)->not->toBeNull();
});

it('offers a bare display mode for the kitchen screen', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    $url = route('filament.admin.pages.kitchen', ['tenant' => $tenant->slug]);

    $this->get($url)->assertOk()->assertSee('fi-sidebar')->assertSee('Layar dapur');
    $this->get($url.'?display=1')->assertOk()->assertDontSee('fi-sidebar')->assertSee('Keluar mode layar')->assertSee('Sedang Dimasak');
});

it('shows a QRIS order on the board only once it is paid', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    $sale = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-QR', 'status' => 'pending', 'source' => 'customer', 'payment_method' => 'qris', 'payment_status' => 'pending', 'grand_total' => 1000]);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-CTR', 'status' => 'pending', 'source' => 'customer', 'payment_method' => 'counter', 'payment_status' => 'pending', 'grand_total' => 1000]);

    Livewire::test(Kitchen::class)->assertDontSee('INV-QR')->assertSee('INV-CTR');

    $sale->update(['payment_status' => 'paid']);
    Livewire::test(Kitchen::class)->assertSee('INV-QR');
});

it('does not keep scanning orders older than a day that were never closed', function () {
    $tenant = Tenant::factory()->create();
    $old = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-OLD', 'status' => 'completed', 'payment_method' => 'cash', 'grand_total' => 1000]);
    DB::table('sales')->where('id', $old->id)->update(['created_at' => now()->subDays(2)]);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-NEW', 'status' => 'completed', 'payment_method' => 'cash', 'grand_total' => 1000]);

    expect(KitchenBoard::pending($tenant->id)->pluck('invoice_number')->all())->toBe(['INV-NEW']);
});

it('marks kitchen tickets older than a day as done when the board opens', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    $old = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-OLD', 'status' => 'completed', 'payment_method' => 'cash', 'grand_total' => 1000, 'served_at' => now()]);
    DB::table('sales')->where('id', $old->id)->update(['created_at' => now()->subDays(2)]);
    $new = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-NEW', 'status' => 'completed', 'payment_method' => 'cash', 'grand_total' => 1000]);

    Livewire::test(Kitchen::class)->assertOk()->assertSee('INV-NEW')->assertDontSee('INV-OLD');

    expect($old->fresh()->kitchen_completed_at)->not->toBeNull()
        ->and($new->fresh()->kitchen_completed_at)->toBeNull();
});
