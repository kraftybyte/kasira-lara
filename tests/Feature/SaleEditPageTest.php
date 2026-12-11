<?php

use App\Filament\Resources\Sales\Pages\EditSale;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('a cashier with the sale permissions can open and save the transaction edit form', function () {
    $role = Role::create(['name' => 'owner']);
    foreach (['ViewAny:Sale', 'View:Sale', 'Update:Sale'] as $name) {
        $role->permissions()->attach(Permission::create(['name' => $name])->id);
    }
    $tenant = Tenant::factory()->create(['slug' => 'kasira-demo']);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    $sale = Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-E1', 'status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash', 'grand_total' => 10000]);

    $this->get(route('filament.admin.resources.sales.edit', ['tenant' => 'kasira-demo', 'record' => $sale]))->assertOk();

    Livewire::test(EditSale::class, ['record' => $sale->getRouteKey()])
        ->assertFormFieldDoesNotExist('grand_total')
        ->assertFormFieldDoesNotExist('status')
        ->fillForm(['notes' => 'dibayar belakangan'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($sale->fresh()->notes)->toBe('dibayar belakangan');
});
