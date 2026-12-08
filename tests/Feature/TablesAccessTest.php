<?php

use App\Filament\Pages\Tables\TablesOverview;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('opens Meja for a cashier once the role is granted View:TablesOverview', function () {
    $role = Role::firstOrCreate(['name' => 'cashier']);
    $cashier = User::factory()->create();
    $cashier->assignRole($role);

    $this->actingAs($cashier);
    expect(TablesOverview::canAccess())->toBeFalse();

    $role->givePermissionTo(Permission::firstOrCreate(['name' => 'View:TablesOverview']));

    $this->actingAs($cashier->fresh());
    expect(TablesOverview::canAccess())->toBeTrue();
});
