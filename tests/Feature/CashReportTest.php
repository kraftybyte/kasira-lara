<?php

use App\Filament\Resources\Sales\Pages\DailySummary;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('counts cash sales at the sale total, not the money handed over', function () {
    Role::create(['name' => 'owner'])->givePermissionTo(Permission::create(['name' => 'ViewAny:Sale']));
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);
    $this->actingAs($owner);
    Filament::setTenant($tenant);
    Sale::create(['tenant_id' => $tenant->id, 'invoice_number' => 'INV-C1', 'status' => 'completed', 'payment_method' => 'cash', 'subtotal' => 85000, 'grand_total' => 85000, 'paid_amount' => 100000, 'change_amount' => 15000]);

    $summary = Livewire::test(DailySummary::class)->instance()->getSummaryData();

    expect((float) $summary['cash_total'])->toBe(85000.0)
        ->and((float) $summary['cash_in_drawer'])->toBe(85000.0);
});
