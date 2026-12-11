<?php

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['super_admin', 'owner', 'cashier', 'kitchen'] as $name) {
        Role::create(['name' => $name]);
    }
});

it('lets only super admins manage roles', function () {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    expect(RoleResource::canViewAny())->toBeFalse()
        ->and(RoleResource::canEdit(Role::findByName('cashier')))->toBeFalse()
        ->and(RoleResource::canDelete(Role::findByName('cashier')))->toBeFalse();

    // Izin Shield *:Role pun tidak cukup: peran berlaku global untuk semua tenant
    Role::findByName('owner')->givePermissionTo(Permission::create(['name' => 'Update:Role']));
    $this->actingAs($owner->fresh());

    expect(RoleResource::canEdit(Role::findByName('cashier')))->toBeFalse();

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $this->actingAs($admin);

    expect(RoleResource::canViewAny())->toBeTrue();
});

it('does not let an owner hand out the owner or super admin role', function () {
    $tenantMine = Tenant::factory()->create(['plan' => 'pro']);
    $tenantOther = Tenant::factory()->create();
    foreach (['ViewAny:User', 'Create:User'] as $permission) {
        Permission::create(['name' => $permission])->assignRole('owner', 'super_admin');
    }
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenantMine->id, ['status' => 'active']);
    $this->actingAs($owner->fresh());
    Filament::setTenant($tenantMine);

    // Id dikirim langsung, seperti request yang diubah di browser: daftar pilihan di UI tidak melindungi
    $data = [
        'name' => 'Baru',
        'email' => 'baru@example.com',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
        'roles' => [Role::findByName('super_admin')->id],
        'tenants' => [$tenantOther->id],
    ];

    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('create')->table(), $data)
        ->assertHasActionErrors(['roles.0', 'tenants.0']);

    expect(User::where('email', 'baru@example.com')->exists())->toBeFalse();

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $this->actingAs($admin->fresh());

    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('create')->table(), $data)
        ->assertHasNoActionErrors();

    $created = User::where('email', 'baru@example.com')->firstOrFail();
    expect($created->hasRole('super_admin'))->toBeTrue()
        ->and($created->tenants()->pluck('tenants.id')->all())->toBe([$tenantOther->id]);
});
