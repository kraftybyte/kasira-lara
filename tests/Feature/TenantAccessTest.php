<?php

use App\Models\Tenant;
use App\Models\User;
use Spatie\Permission\Models\Role;

it('keeps the owner of a deactivated tenant out of its panel', function () {
    Role::create(['name' => 'owner']);
    $tenant = Tenant::factory()->create(['slug' => 'toko-tutup', 'is_active' => false]);
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $owner->tenants()->attach($tenant->id, ['status' => 'active']);

    expect($owner->canAccessTenant($tenant))->toBeFalse();

    $this->actingAs($owner)->get('/admin/toko-tutup')->assertForbidden();
});
